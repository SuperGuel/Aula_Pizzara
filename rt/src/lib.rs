//! Servicio de pizarra en tiempo real.
//! - auth: revisa el "ticket" (JWT) que entrega Laravel
//! - room: las reglas de la pizarra (lápiz, cola, trazos)
//! - store: guarda los trazos en un archivo por clase
//! - server: WebSocket y rutas HTTP
pub mod auth;
pub mod room;
pub mod server;
pub mod store;
