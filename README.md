# Aula Pizarra

Un aula virtual sencilla para practicar: un profesor crea grupos y clases, los alumnos se unen con un código, y durante la clase todos ven una **pizarra compartida en tiempo real**.

Está hecho con dos piezas que se hablan entre sí:

- **web/** es la aplicación en **Laravel** (PHP). Se encarga de las cuentas, los grupos, las clases y de decidir quién puede entrar a cada aula.
- **rt/** es un programa en **Rust**. Se encarga solo de la pizarra: recibe los trazos de todos por WebSocket y se los reparte al instante, y controla quién tiene el lápiz.

Se me ocurrió juntar ideas de tres proyectos que me pasaste: del de Rust tomé la idea de que **solo una persona dibuja a la vez** (con turnos y una cola); del de Laravel tomé la parte de **grupos, roles y clases**; y del de Next.js tomé el diseño de la pantalla de pizarra y los roles (profesor, alumno, admin). No copié código de ninguno, lo escribí desde cero y más simple.

## Cómo se hablan Laravel y Rust

1. La persona inicia sesión en Laravel.
2. Al entrar al aula, el navegador le pide a Laravel un **ticket** (un papelito firmado que dura 60 segundos y dice quién eres, tu rol y a qué clase vas).
3. El navegador le muestra ese ticket a Rust. Rust revisa la firma, y si es buena, te deja entrar a la pizarra.

Por eso Laravel y Rust comparten un secreto (`AULA_JWT_SECRET` en Laravel y `JWT_SECRET` en Rust). Tienen que ser **idénticos**.

## Lo que necesitas instalar

- PHP 8.3 o más nuevo (con las extensiones `pdo_sqlite`, `mbstring`, `openssl`) y Composer. Si ya usas PhpStorm con PHP 8.5, ya lo tienes.
- Rust: https://rustup.rs (en Windows también te va a pedir las "Build Tools de Visual Studio"; el instalador te guía).
- Git.

## Ponerlo a funcionar (Windows / PowerShell)

Abre **dos** ventanas de PowerShell.

**Ventana 1: Laravel**

```powershell
cd web
composer install
copy .env.example .env
php artisan key:generate
New-Item database\database.sqlite -ItemType File
php artisan migrate --seed
php artisan serve
```

Se abre en http://localhost:8000

**Ventana 2: Rust**

```powershell
cd rt
.\iniciar.ps1
```

La primera vez tarda unos minutos porque descarga y compila cosas. Cuando diga `pizarra-rt escuchando en 0.0.0.0:8081` ya está.

Si PowerShell no te deja ejecutar el script, corre esto una vez: `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned`.

En Linux o Mac es igual pero con `cp .env.example .env`, `touch database/database.sqlite` y `./iniciar.sh`.

## Usuarios de prueba

Todos con la contraseña `password`:

| Correo | Rol |
|---|---|
| admin@aula.test | admin |
| profe@aula.test | profesor |
| ana@aula.test | alumno |
| beto@aula.test | alumno |

Ya viene un grupo de prueba (código `DEMO23`) con una clase.

## Probarlo

1. En una ventana normal entra como **profe**, abre el grupo, y pulsa **Iniciar clase**.
2. En una ventana de incógnito entra como **ana** y entra al aula desde el panel.
3. Ana pulsa **Pedir lápiz** y dibuja: el profe lo ve al instante. El profe siempre puede dibujar sin pedir lápiz.
4. En otra ventana entra como **beto** y pide el lápiz: queda en cola y pasa a él cuando Ana lo suelta (o cuando pasan 30 segundos sin que Ana haga nada).
5. El profe puede quitar el lápiz, limpiar la pizarra y finalizar la clase. Lo dibujado se guarda en `rt/data/` y si reinicias Rust, la pizarra sigue igual.

## Reglas que tiene la pizarra

- Solo quien tiene el lápiz dibuja (el profesor siempre puede).
- El lápiz dura 30 segundos si no haces nada; mientras dibujas se renueva solo.
- Los que piden el lápiz esperan en una cola, en orden.
- Solo el profesor puede limpiar la pizarra o quitar el lápiz.
- Si el navegador reenvía un trazo por una desconexión, no se duplica.
- Una clase por grupo en vivo a la vez (lo garantiza la base de datos).

## Pruebas automáticas

```powershell
cd web
php artisan test        # 24 pruebas de Laravel

cd ..\rt
cargo test              # 19 pruebas de Rust (incluye una con WebSockets reales)
```

## Qué falta (a propósito lo dejé simple)

- No hay videollamada ni compartir pantalla (el proyecto de Next.js usaba LiveKit para eso).
- No hay varias páginas en la pizarra ni deshacer.
- Rust guarda los trazos en un archivo de texto por clase. Para algo grande conviene una base de datos.
- Antes de ponerlo en internet de verdad: cambia los secretos del `.env`, usa HTTPS (`wss://`), y pon `APP_DEBUG=false`.

## Estructura

```
aula-sync/
├── web/   Laravel: controladores, modelos, vistas y public/js/pizarra.js (el dibujo en el navegador)
└── rt/    Rust: src/auth.rs (revisa tickets), src/room.rs (reglas), src/store.rs (guarda), src/server.rs (WebSocket)
```
