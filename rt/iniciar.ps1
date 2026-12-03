# Arranca el servicio de pizarra en Windows (PowerShell).
# Estos dos valores deben ser IGUALES a los del archivo .env de la carpeta web.
$env:JWT_SECRET = "cambia-este-secreto-por-uno-largo-123456"
$env:SERVICE_TOKEN = "cambia-este-token-de-servicio"
$env:PORT = "8081"
$env:DATA_DIR = "./data"
cargo run --release
