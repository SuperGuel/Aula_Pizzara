# Cómo subir Aula Sync a tu Git (paso a paso)

Estas instrucciones son para GitHub, pero en GitLab o Bitbucket son casi iguales.

## Antes de empezar

1. Descomprime el zip. Te queda una carpeta `aula-sync`.
2. Verifica que tengas Git: abre PowerShell y escribe `git --version`. Si dice que no existe, instálalo desde https://git-scm.com/download/win y vuelve a abrir PowerShell.
3. Entra a tu cuenta de GitHub y crea un repositorio nuevo (botón verde **New**). Ponle el nombre que quieras, por ejemplo `aula-sync`. **No marques** "Add a README" ni ".gitignore" ni licencia: déjalo vacío. Al crearlo, GitHub te muestra una dirección parecida a `https://github.com/tu-usuario/aula-sync.git`. Cópiala.

## Subirlo desde PowerShell

Estos comandos van uno por uno. Reemplaza lo que está entre `< >` con tus datos.

```powershell
cd D:\ruta\donde\esta\aula-sync

git init
git config user.name "Tu Nombre"
git config user.email "tu-correo@ejemplo.com"
```

Eso solo prepara la carpeta. Ahora revisa qué se va a subir:

```powershell
git add .
git status
```

Debe aparecer una lista verde de archivos. **No debe aparecer** ninguna carpeta `vendor`, ni `target`, ni `node_modules`, ni un archivo `.env`. Ya están en el `.gitignore` para que no se suban (el `.env` tiene tus contraseñas y nunca se sube). Si ves alguno, avísame antes de seguir.

Si todo se ve bien:

```powershell
git commit -m "Primer commit: Aula Sync (Laravel + Rust)"
git branch -M main
git remote add origin <la-direccion-que-copiaste>
git push -u origin main
```

La primera vez que hagas `push`, Windows abre una ventana para iniciar sesión en GitHub en el navegador. Inicia sesión, acepta, y listo. Recarga la página de tu repositorio y ya deben aparecer los archivos.

## Si algo sale mal

- **"remote origin already exists"**: ya habías puesto una dirección. Corrige con `git remote set-url origin <la-direccion>`.
- **"Author identity unknown"**: faltó el `git config user.name` / `user.email` de arriba.
- **Te pide usuario y contraseña y la contraseña no funciona**: GitHub ya no acepta la contraseña normal por consola. Usa la ventana del navegador, o crea un "Personal access token" en GitHub (Settings > Developer settings) y pégalo donde pide la contraseña.
- **"failed to push some refs"**: seguramente creaste el repositorio con README. Lo más fácil es borrar el repositorio en GitHub y crearlo otra vez vacío.
- **Subiste por error el `.env`**: cambia de inmediato los secretos que tenía y avísame para ayudarte a quitarlo del historial.

## Si prefieres hacerlo desde PhpStorm

1. Abre la carpeta `aula-sync` como proyecto.
2. Menú **Git > Create Git Repository** y elige esa misma carpeta.
3. Abre la pestaña **Commit** (ícono a la izquierda), marca los archivos, escribe un mensaje y pulsa **Commit**.
4. Menú **Git > Manage Remotes**, agrega un remote llamado `origin` con la dirección de tu repositorio.
5. Menú **Git > Push**.

## Para los siguientes cambios

Cada vez que modifiques algo:

```powershell
git add .
git commit -m "Describe lo que cambiaste"
git push
```

## Un último detalle

El proyecto no trae `composer.lock` porque se genera cuando corres `composer install` la primera vez. Después de ese primer `composer install`, haz `git add web/composer.lock` y un commit: así cualquiera que baje tu proyecto instala exactamente las mismas versiones.
