# Subir AmoraBambora al hosting (sin terminal)

El hosting necesita **PHP 8.4.1 o superior** (con `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `curl`, `openssl`), MySQL/MariaDB, Apache o LiteSpeed y **HTTPS**.

## Primera vez

1. En tu computadora, enciende Laragon y ejecuta `empaquetar.ps1`. Crea `hosting/amorabambora.zip` y `hosting/amorabambora.sql`.
2. En el panel del hosting crea una base de datos y su usuario. En phpMyAdmin entra a esa base e **importa** `amorabambora.sql`.
3. Sube `amorabambora.zip` a `public_html` (que debe estar vacío) y extráelo ahí.
4. Cambia el nombre de `.env.produccion` a `.env` y edítalo:
   - `APP_URL`: tu dominio con `https://`.
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: los del paso 2.
   - `MAIL_*`: la cuenta de correo del hosting (confirmaciones y recuperación de contraseña).
   - No cambies `APP_KEY` después: con ella se cifran las credenciales de Mercado Pago.
5. `storage`, `bootstrap/cache` y `public/uploads` deben poder escribirse (permiso 755, o 775 si el hosting lo pide).
6. Entra a `https://tu-dominio/login` con `ramon.morales` y la contraseña que uses en tu computadora (`gerente`, `recepcion` y `estilista` traen `Amora2026`). **Cambia enseguida las cuatro contraseñas** (o desactívalos) en Administración → Usuarios, y ponles su correo real: ahí llega la recuperación de contraseña.

## Mercado Pago

En **Administración → Configuración**:

1. Pega el Access Token de producción y guarda.
2. Copia la dirección de webhooks y regístrala en tu aplicación de Mercado Pago Developers con los eventos **Pagos** y **Order (Mercado Pago)**.
3. Pega la clave secreta que te da y guarda.
4. Para la terminal: vincula la Point a la misma cuenta, pulsa **Buscar mis terminales**, elige **Usar esta** y reiníciala.

Haz un cobro real pequeño en línea y otro en la terminal, y devuélvelos desde el panel, antes de abrir al público.

## Actualizar después

Ejecuta `empaquetar.ps1`, sube el zip y extráelo encima. **No importes el SQL otra vez** (borraría tus reservaciones). El zip no trae `.env`, así que el tuyo se conserva; las imágenes de `public/uploads` también. Después borra el contenido de `storage/framework/views`. Si la actualización cambia tablas, trae su propio SQL en `database/actualizaciones`: impórtalo una sola vez en phpMyAdmin antes de extraer el zip.

Respalda la base y `public/uploads` con frecuencia.
