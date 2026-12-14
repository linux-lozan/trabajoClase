# Configuración del back-end

## Alcance

Este back-end contiene la configuración Docker de Laravel y MySQL, los modelos
Eloquent correspondientes al esquema definido en `data-base/sabitech_.sql`,
migraciones para las tablas del dominio y recursos API CRUD para roles, salas,
usuarios, charlas, reservas, asistencias y notificaciones. La página de charlas
del frontend consume `/api/charlas` mediante el proxy de desarrollo de Vite.
El inicio y cierre de sesión usan sesiones de Laravel. Los recursos CRUD siguen
sin protección por autenticación; iniciar sesión no sustituye a implementar
autorización.

## Arranque local con Docker

1. Copia `app/.env.example` a `app/.env`.
2. Desde esta carpeta, inicia la base de datos, Laravel y el frontend:

   ```powershell
   docker compose up --build -d
   ```

   El servicio `frontend` ejecuta `npm run dev` dentro de Docker. La web queda
   disponible en `http://localhost:5173`, Laravel en `http://localhost:8080`
   y Vite reenvía `/api` al servicio `web` dentro de la red de Compose.

3. Genera la clave de Laravel dentro del contenedor (solo la primera vez):

   ```powershell
   docker compose exec web php artisan key:generate
   ```

4. Aplica las migraciones y carga los datos de demostración comunes (3 salas,
   un organizador y 5 charlas):

   ```powershell
   docker compose exec web php artisan migrate
   docker compose exec web php artisan db:seed
   ```

   Para ver la salida de Vite:

   ```powershell
   docker compose logs -f frontend
   ```

   El seeder `CharlasDemoSeeder` puede ejecutarse varias veces sin duplicar
   filas. Si alguien necesita un dato que deba ver todo el equipo, que lo añada
   al seeder en lugar de insertarlo a mano en su base de datos local.
   Organizador de prueba: `organizador@gmail.com` / `1234`.

## Confirmaciones por correo

Al crear una reserva válida, Laravel crea y envía el correo
`ReservaConfirmadaMail`. El envío no bloquea la reserva: tanto un envío correcto
como un error se guardan en `notificaciones_email`, por lo que se puede auditar
desde `GET /api/notificaciones-email`.

Para desarrollo se incluye Mailpit. Tras levantar Compose, su bandeja local
está disponible en `http://localhost:8025`. No entrega mensajes a Internet:
permite demostrar y comprobar los correos con seguridad.

Si ya tienes un archivo `app/.env`, actualiza sus variables de correo y reinicia
los servicios para usar Mailpit:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_FROM_ADDRESS="no-reply@sabitech.test"
MAIL_FROM_NAME="SABITECH"
```

Para producción solo hay que sustituir esas variables por las credenciales SMTP
del proveedor elegido. El código de la reserva no cambia.

MySQL inicializa el esquema desde `../data-base/sabitech_.sql` al crear por
primera vez el volumen de datos. El script de inicialización no se vuelve a
ejecutar si el volumen ya contiene una base inicializada. No borres ese volumen
si contiene datos que quieras conservar.

Los valores `change-me` son únicamente credenciales locales de desarrollo. Para
otros entornos, define contraseñas propias en las variables que usa Compose y en
`app/.env`.

## API disponible

Las rutas API se definen en `routes/api.php` usando recursos CRUD. El inicio de
sesión está disponible en `POST /api/login`, la sesión actual en `GET /api/user`
y el cierre en `POST /api/logout`. React obtiene antes el token CSRF desde
`GET /api/csrf-cookie`. Las cuentas locales creadas por el seeder son:
administrador `admin@gmail.com` / `1234` y usuario normal
`usuario@gmail.com` / `1234`. Cambia estas contraseñas antes de usarlas fuera
del entorno local de desarrollo.

En Docker Compose, Vite reenvía las peticiones `/api` a `http://web:80`; el
nombre `web` identifica el contenedor de Laravel en la red interna. Para ejecutar
el frontend fuera de Docker, usa `npm run dev` desde `front-end/proyecto-react`;
en ese caso el proxy usa por defecto `http://localhost:8080` y puede ajustarse
con `API_PROXY_TARGET`.

## Modelos Eloquent

Los modelos están en `app/app/Models` y se mapean explícitamente a las tablas y
claves primarias del SQL:

| Modelo | Tabla | Clave primaria |
|---|---|---|
| `Role` | `roles` | `id_rol` |
| `Sala` | `salas` | `id_sala` |
| `User` | `usuarios` | `id_usuario` |
| `Charla` | `charlas` | `id_charla` |
| `Reserva` | `reservas` | `id_reserva` |
| `Asistencia` | `asistencias` | `id_asistencia` |
| `NotificacionEmail` | `notificaciones_email` | `id_email` |

Se declaran las relaciones Eloquent y los casts para fechas, valores booleanos,
capacidades y hashes de contraseña. El SQL no define tablas de ponentes ni una
tabla intermedia de ponentes, así que no hay modelos o relaciones Eloquent para
ellas.

El esquema puede inicializarse desde el SQL proporcionado o mediante las
migraciones del dominio. Estas migraciones omiten la creación de tablas que ya
existen, para evitar recrearlas sobre una base inicializada con el SQL. Comprueba
el estado de las migraciones antes de usarlas en una base con datos y conserva
el volumen existente.
