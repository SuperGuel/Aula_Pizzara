//! Prueba completa: levanta el servidor de verdad y se conecta con WebSockets reales.
use futures_util::{SinkExt, StreamExt};
use pizarra_rt::{auth, server};
use serde_json::{json, Value};
use std::time::{Duration, SystemTime, UNIX_EPOCH};
use tokio_tungstenite::{connect_async, tungstenite::Message};

const SECRET: &str = "secreto-de-pruebas-1234";

async fn start() -> String {
    let dir =
        std::env::temp_dir().join(format!("pizarra-e2e-{}-{}", std::process::id(), rand_id()));
    let app = server::build(server::Config {
        jwt_secret: SECRET.into(),
        service_token: "tok".into(),
        data_dir: dir.to_string_lossy().into(),
    });
    let listener = tokio::net::TcpListener::bind("127.0.0.1:0").await.unwrap();
    let addr = listener.local_addr().unwrap();
    tokio::spawn(async move { axum::serve(listener, app).await.unwrap() });
    format!("127.0.0.1:{}", addr.port())
}

fn rand_id() -> u128 {
    SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap()
        .as_nanos()
}

fn ticket(sub: &str, role: &str, lesson: u64) -> String {
    let exp = SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap()
        .as_secs()
        + 300;
    auth::sign(
        &json!({"iss":"aula-sync-web","aud":"pizarra-rt","sub":sub,"name":sub,"role":role,"lesson":lesson,"exp":exp}).to_string(),
        SECRET,
    )
}

type Ws =
    tokio_tungstenite::WebSocketStream<tokio_tungstenite::MaybeTlsStream<tokio::net::TcpStream>>;

async fn join(addr: &str, sub: &str, role: &str, lesson: u64) -> Ws {
    let (ws, _) = connect_async(format!(
        "ws://{addr}/ws?ticket={}",
        ticket(sub, role, lesson)
    ))
    .await
    .unwrap();
    ws
}

async fn send(ws: &mut Ws, v: Value) {
    ws.send(Message::Text(v.to_string().into())).await.unwrap();
}

/// Lee mensajes hasta encontrar uno que cumpla la condición (o se acaba el tiempo).
async fn wait_for(ws: &mut Ws, f: impl Fn(&Value) -> bool) -> Value {
    tokio::time::timeout(Duration::from_secs(5), async {
        loop {
            if let Some(Ok(Message::Text(t))) = ws.next().await {
                let v: Value = serde_json::from_str(t.as_str()).unwrap();
                if f(&v) {
                    return v;
                }
            }
        }
    })
    .await
    .expect("no llegó el mensaje esperado")
}

fn is_type(t: &'static str) -> impl Fn(&Value) -> bool {
    move |v| v["type"] == t
}

fn stroke(op: &str) -> Value {
    json!({"type":"stroke.commit","client_op_id":op,"stroke":{"color":"#ff0000","width":4,"points":[[0.1,0.1],[0.5,0.5]]}})
}

#[tokio::test]
async fn sin_ticket_valido_no_entra() {
    let addr = start().await;
    assert!(connect_async(format!("ws://{addr}/ws?ticket=basura"))
        .await
        .is_err());
}

#[tokio::test]
async fn clase_completa_con_lapiz_y_cola() {
    let addr = start().await;
    let mut profe = join(&addr, "profe", "profesor", 1).await;
    wait_for(&mut profe, is_type("state")).await;
    let mut ana = join(&addr, "ana", "alumno", 1).await;
    let st = wait_for(&mut ana, is_type("state")).await;
    assert_eq!(st["strokes"].as_array().unwrap().len(), 0);

    // Ana intenta dibujar sin lápiz: error
    send(&mut ana, stroke("a0")).await;
    let err = wait_for(&mut ana, is_type("error")).await;
    assert_eq!(err["code"], "no_pencil");

    // Ana pide el lápiz y dibuja; el profesor lo ve
    send(&mut ana, json!({"type":"pencil.request"})).await;
    wait_for(&mut ana, |v| {
        v["type"] == "pencil" && v["holder"]["id"] == "ana"
    })
    .await;
    send(&mut ana, stroke("a1")).await;
    let visto = wait_for(&mut profe, is_type("stroke")).await;
    assert_eq!(visto["stroke"]["by"], "ana");

    // Beto pide el lápiz: queda en cola; cuando Ana lo suelta, pasa a Beto
    let mut beto = join(&addr, "beto", "alumno", 1).await;
    wait_for(&mut beto, is_type("state")).await;
    send(&mut beto, json!({"type":"pencil.request"})).await;
    wait_for(&mut beto, |v| {
        v["type"] == "pencil" && v["queue"][0]["id"] == "beto"
    })
    .await;
    send(&mut ana, json!({"type":"pencil.release"})).await;
    wait_for(&mut beto, |v| {
        v["type"] == "pencil" && v["holder"]["id"] == "beto"
    })
    .await;

    // Un alumno no puede limpiar; el profesor sí
    send(&mut beto, json!({"type":"board.clear"})).await;
    assert_eq!(
        wait_for(&mut beto, is_type("error")).await["code"],
        "only_teacher"
    );
    send(&mut profe, json!({"type":"board.clear"})).await;
    wait_for(&mut ana, is_type("cleared")).await;

    // Quien llega tarde recibe la pizarra tal como está (vacía)
    let mut tarde = join(&addr, "caro", "alumno", 1).await;
    assert_eq!(
        wait_for(&mut tarde, is_type("state")).await["strokes"]
            .as_array()
            .unwrap()
            .len(),
        0
    );
}

#[tokio::test]
async fn trazo_reenviado_no_se_duplica_y_lo_guardado_llega_a_quien_entra() {
    let addr = start().await;
    let mut profe = join(&addr, "profe", "profesor", 2).await;
    wait_for(&mut profe, is_type("state")).await;
    send(&mut profe, stroke("x1")).await;
    send(&mut profe, stroke("x1")).await; // mismo id: duplicado
    send(&mut profe, stroke("x2")).await;
    wait_for(&mut profe, |v| {
        v["type"] == "stroke" && v["stroke"]["id"] == 2
    })
    .await;

    let mut otro = join(&addr, "ana", "alumno", 2).await;
    let st = wait_for(&mut otro, is_type("state")).await;
    assert_eq!(st["strokes"].as_array().unwrap().len(), 2);
    assert_eq!(st["version"], 2);
}

#[tokio::test]
async fn clases_distintas_no_se_mezclan() {
    let addr = start().await;
    let mut a = join(&addr, "profe", "profesor", 10).await;
    wait_for(&mut a, is_type("state")).await;
    send(&mut a, stroke("k1")).await;
    wait_for(&mut a, is_type("stroke")).await;
    let mut b = join(&addr, "profe2", "profesor", 11).await;
    assert_eq!(
        wait_for(&mut b, is_type("state")).await["strokes"]
            .as_array()
            .unwrap()
            .len(),
        0
    );
}

#[tokio::test]
async fn cerrar_clase_requiere_token_y_avisa() {
    let addr = start().await;
    let mut profe = join(&addr, "profe", "profesor", 5).await;
    wait_for(&mut profe, is_type("state")).await;
    let client = tokio::net::TcpStream::connect(&addr).await.unwrap();
    drop(client);
    // petición HTTP a mano para no meter otra dependencia
    use tokio::io::{AsyncReadExt, AsyncWriteExt};
    for (tok, esperado) in [("malo", "401"), ("tok", "204")] {
        let mut s = tokio::net::TcpStream::connect(&addr).await.unwrap();
        let req = format!("POST /internal/lessons/5/close HTTP/1.1\r\nHost: x\r\nX-Service-Token: {tok}\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
        s.write_all(req.as_bytes()).await.unwrap();
        let mut resp = String::new();
        s.read_to_string(&mut resp).await.unwrap();
        assert!(
            resp.starts_with(&format!("HTTP/1.1 {esperado}")),
            "respuesta: {resp}"
        );
    }
    wait_for(&mut profe, is_type("closed")).await;
}
