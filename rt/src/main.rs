use pizarra_rt::server::{build, Config};

#[tokio::main]
async fn main() {
    let jwt_secret = std::env::var("JWT_SECRET").unwrap_or_default();
    if jwt_secret.len() < 16 {
        eprintln!("Falta JWT_SECRET (mínimo 16 caracteres). Debe ser el MISMO que pusiste en el .env de Laravel.");
        std::process::exit(1);
    }
    let cfg = Config {
        jwt_secret,
        service_token: std::env::var("SERVICE_TOKEN").unwrap_or_default(),
        data_dir: std::env::var("DATA_DIR").unwrap_or_else(|_| "./data".into()),
    };
    let port = std::env::var("PORT").unwrap_or_else(|_| "8081".into());
    let addr = format!("0.0.0.0:{port}");
    let listener = tokio::net::TcpListener::bind(&addr)
        .await
        .expect("no pude abrir el puerto");
    println!("pizarra-rt escuchando en {addr}");
    axum::serve(listener, build(cfg)).await.unwrap();
}
