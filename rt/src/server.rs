use crate::auth::{self, Claims};
use crate::room::{Out, Person, Room, RoomError, StrokeIn};
use crate::store::Store;
use axum::{
    extract::{
        ws::{Message, WebSocket, WebSocketUpgrade},
        Path, Query, State,
    },
    http::{HeaderMap, StatusCode},
    response::{IntoResponse, Response},
    routing::{get, post},
    Json, Router,
};
use futures_util::{SinkExt, StreamExt};
use serde::Deserialize;
use serde_json::json;
use std::{
    collections::HashMap,
    sync::{Arc, Mutex},
    time::{Duration, Instant, SystemTime, UNIX_EPOCH},
};
use tokio::sync::broadcast;

pub struct Config {
    pub jwt_secret: String,
    pub service_token: String,
    pub data_dir: String,
}

struct RoomHandle {
    room: Mutex<Room>,
    tx: broadcast::Sender<String>,
}

pub struct App {
    cfg: Config,
    store: Store,
    rooms: Mutex<HashMap<u64, Arc<RoomHandle>>>,
    started: Instant,
}

pub fn build(cfg: Config) -> Router {
    let app = Arc::new(App {
        store: Store::new(&cfg.data_dir),
        cfg,
        rooms: Mutex::new(HashMap::new()),
        started: Instant::now(),
    });
    Router::new()
        .route("/health", get(health))
        .route("/ws", get(ws_entry))
        .route("/internal/lessons/{id}/close", post(close_lesson))
        .with_state(app)
}

fn now_ms(app: &App) -> u64 {
    app.started.elapsed().as_millis() as u64
}

fn now_secs() -> u64 {
    SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap()
        .as_secs()
}

async fn health() -> Json<serde_json::Value> {
    Json(json!({ "status": "ok" }))
}

fn room_for(app: &App, lesson: u64) -> Arc<RoomHandle> {
    let mut rooms = app.rooms.lock().unwrap();
    rooms
        .entry(lesson)
        .or_insert_with(|| {
            let (tx, _) = broadcast::channel(256);
            Arc::new(RoomHandle {
                room: Mutex::new(app.store.load(lesson)),
                tx,
            })
        })
        .clone()
}

/// Laravel llama aquí cuando el profesor termina la clase.
async fn close_lesson(
    State(app): State<Arc<App>>,
    Path(id): Path<u64>,
    headers: HeaderMap,
) -> StatusCode {
    let ok = headers
        .get("x-service-token")
        .and_then(|v| v.to_str().ok())
        .is_some_and(|t| !app.cfg.service_token.is_empty() && t == app.cfg.service_token);
    if !ok {
        return StatusCode::UNAUTHORIZED;
    }
    if let Some(h) = app.rooms.lock().unwrap().remove(&id) {
        let _ = h.tx.send(json!({ "type": "closed" }).to_string());
    }
    StatusCode::NO_CONTENT
}

#[derive(Deserialize)]
struct WsQuery {
    ticket: String,
}

async fn ws_entry(
    State(app): State<Arc<App>>,
    Query(q): Query<WsQuery>,
    ws: WebSocketUpgrade,
) -> Response {
    match auth::verify(&q.ticket, &app.cfg.jwt_secret, now_secs()) {
        Ok(claims) => ws.on_upgrade(move |socket| session(socket, app, claims)),
        Err(_) => (StatusCode::UNAUTHORIZED, "ticket inválido o vencido").into_response(),
    }
}

#[derive(Deserialize)]
#[serde(tag = "type")]
enum Cmd {
    #[serde(rename = "pencil.request")]
    PencilRequest,
    #[serde(rename = "pencil.release")]
    PencilRelease,
    #[serde(rename = "pencil.renew")]
    PencilRenew,
    #[serde(rename = "pencil.revoke")]
    PencilRevoke,
    #[serde(rename = "stroke.commit")]
    StrokeCommit {
        client_op_id: String,
        stroke: StrokeIn,
    },
    #[serde(rename = "board.clear")]
    BoardClear,
    #[serde(rename = "ping")]
    Ping,
}

/// Estado completo de la pizarra (se arma dentro de una función para soltar el candado antes de enviar).
fn state_json(app: &App, h: &RoomHandle, me: &Person) -> String {
    let mut room = h.room.lock().unwrap();
    let tick = room.tick(now_ms(app));
    broadcast_all(h, &tick);
    json!({
        "type": "state",
        "you": me,
        "version": room.version,
        "strokes": room.strokes,
        "pencil": room.pencil_state(),
    })
    .to_string()
}

fn broadcast_all(h: &RoomHandle, outs: &[Out]) {
    for o in outs {
        let _ = h.tx.send(serde_json::to_string(o).unwrap());
    }
}

fn error_msg(e: &RoomError) -> String {
    json!({ "type": "error", "code": e.code(), "message": e.message() }).to_string()
}

async fn session(socket: WebSocket, app: Arc<App>, claims: Claims) {
    let lesson = claims.lesson;
    let me = Person {
        id: claims.sub.clone(),
        name: claims.name.clone(),
        teacher: claims.role != "alumno",
    };
    let handle = room_for(&app, lesson);
    let mut rx = handle.tx.subscribe();
    let (mut sink, mut stream) = socket.split();

    // Lo primero: mandar el estado completo de la pizarra.
    let state = state_json(&app, &handle, &me);
    if sink.send(Message::Text(state.into())).await.is_err() {
        return;
    }

    let mut ticker = tokio::time::interval(Duration::from_secs(2));
    loop {
        tokio::select! {
            incoming = stream.next() => {
                let Some(Ok(msg)) = incoming else { break };
                let Message::Text(text) = msg else {
                    if matches!(msg, Message::Close(_)) { break }
                    continue
                };
                let reply = handle_text(&app, &handle, lesson, &me, text.as_str());
                if let Some(r) = reply {
                    if sink.send(Message::Text(r.into())).await.is_err() { break }
                }
            }
            outgoing = rx.recv() => {
                match outgoing {
                    Ok(text) => {
                        let closing = text.contains("\"type\":\"closed\"");
                        if sink.send(Message::Text(text.into())).await.is_err() { break }
                        if closing { break }
                    }
                    Err(broadcast::error::RecvError::Lagged(_)) => {
                        // Nos quedamos atrás: mandamos el estado completo otra vez.
                        let state = state_json(&app, &handle, &me);
                        if sink.send(Message::Text(state.into())).await.is_err() { break }
                    }
                    Err(_) => break,
                }
            }
            _ = ticker.tick() => {
                let outs = handle.room.lock().unwrap().tick(now_ms(&app));
                broadcast_all(&handle, &outs);
            }
        }
    }

    // Se fue: suelta el lápiz o sale de la cola.
    let outs = handle
        .room
        .lock()
        .unwrap()
        .pencil_release(&me, now_ms(&app));
    broadcast_all(&handle, &outs);
}

/// Procesa un mensaje del navegador. Devuelve texto solo si hay que contestarle a esa persona.
fn handle_text(app: &App, h: &RoomHandle, lesson: u64, me: &Person, text: &str) -> Option<String> {
    let cmd: Cmd = match serde_json::from_str(text) {
        Ok(c) => c,
        Err(_) => {
            return Some(
                json!({"type":"error","code":"bad_message","message":"Mensaje no entendido"})
                    .to_string(),
            )
        }
    };
    let now = now_ms(app);
    let mut room = h.room.lock().unwrap();
    let result: Result<Vec<Out>, RoomError> = match cmd {
        Cmd::Ping => return Some(json!({"type":"pong"}).to_string()),
        Cmd::PencilRequest => Ok(room.pencil_request(me, now)),
        Cmd::PencilRelease => Ok(room.pencil_release(me, now)),
        Cmd::PencilRenew => {
            room.pencil_renew(me, now);
            Ok(vec![])
        }
        Cmd::PencilRevoke => room.pencil_revoke(me, now),
        Cmd::BoardClear => room.clear(me).inspect(|_| app.store.append_clear(lesson)),
        Cmd::StrokeCommit {
            client_op_id,
            stroke,
        } => room
            .commit(me, &client_op_id, stroke, now)
            .map(|(outs, saved)| {
                if let Some(s) = saved {
                    app.store.append_stroke(lesson, &client_op_id, &s);
                }
                outs
            }),
    };
    match result {
        Ok(outs) => {
            broadcast_all(h, &outs);
            None
        }
        Err(e) => Some(error_msg(&e)),
    }
}
