#!/bin/bash
# Lo mismo que iniciar.ps1 pero para Linux / Mac.
export JWT_SECRET="cambia-este-secreto-por-uno-largo-123456"
export SERVICE_TOKEN="cambia-este-token-de-servicio"
export PORT=8081
export DATA_DIR=./data
cargo run --release
