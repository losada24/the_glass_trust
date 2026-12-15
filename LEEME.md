# 2026-12-02 · Migraciones desde la página Deploy (v2)

Reemplaza al paquete 2026-12-02-migraciones-desde-deploy (trae todo lo de ese y lo nuevo).

- Al aplicar un paquete con archivos en `app/Database/Migrations/`, se corre el equivalente a `php spark migrate`
  y se muestra qué migraciones se corrieron, cuáles quedaron pendientes y el error si alguna falla (queda en el historial).
- Tarjeta **Database migrations** en la página Deploy: lista las migraciones pendientes, con
  **Run migrations** (las corre) y, nuevo en v2, casillas + **Mark as done**: marca las que tildes como hechas
  sin correrlas (para cuando el cambio ya está en la base, por ejemplo porque corriste el cambios.sql), y dejan de salir.
  Ambos botones piden la contraseña del admin y quedan en el historial.

## Archivos (subir respetando la estructura)

- app/Controllers/Deploy.php
- app/Views/deploy/index.php
- app/Views/deploy/show.php
- app/Config/Routes.php  (rutas nuevas `POST deploy/migrate` y `POST deploy/migrate/mark-done`)

Routes.php parte de la versión del paquete 2026-11-24-adjuntos-quote-orden (la más reciente, que ya incluye las
rutas de 2026-11-23-usar-remanentes-caja). Si en el servidor todavía no aplicaste esos dos paquetes, aplícalos antes.

## Base de datos

No hay migraciones ni SQL en este paquete. No hace falta correr nada en MySQL (IONOS) ni en Laragon.

## Cómo instalarlo

Por FTP como siempre, o desde la misma página Deploy: subir el .zip, revisar y Apply.

Nunca se incluyen .env, .htaccess, writable/ ni public/uploads/.
