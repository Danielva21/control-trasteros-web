# Control de Trasteros — Web

Web para abrir las puertas de los trasteros desde el móvil y para que el empresario gestione clientes y alquileres.

- **Cliente** → entra y abre sus trasteros (mantener pulsado el botón).
- **Empresario (admin)** → panel para gestionar clientes, trasteros, alquileres y comunicados.
- Un **PLC Siemens S7-1200** abre las cerraduras. **Node-RED** hace de puente entre la web y el PLC.

**Stack:** PHP sin framework · HTML/CSS/JS normales · MariaDB · Node-RED · Grafana. Sin librerías externas.

**Índice:**
1. [Instalación en el servidor (paso a paso)](#1-instalación-en-el-servidor-paso-a-paso) ← **para montarlo en el cuadro**
2. [Conectar con Node-RED](#2-conectar-con-node-red)
3. [Si algo no funciona](#3-si-algo-no-funciona)
4. [Desarrollo en local (XAMPP)](#4-desarrollo-en-local-xampp)
5. [Organización de carpetas](#5-organización-de-carpetas)
6. [Base de datos](#6-base-de-datos)
7. [Seguridad](#7-seguridad)
8. [Estado y lo que falta](#8-estado-y-lo-que-falta)
9. [Personalizar para cada cliente](#9-personalizar-para-cada-cliente) ← **antes de entregar a una empresa**
10. [Grafana (gráficas de actividad)](#10-grafana-gráficas-de-actividad)
11. [Correo de la empresa (día de la instalación)](#11-correo-de-la-empresa-día-de-la-instalación)

---

## 1. Instalación en el servidor (paso a paso)

> Para quien monta el servidor de la instalación (el del cuadro eléctrico). Se hace **una vez por instalación**.
> En los comandos, `php` y `mysql` son los del servidor. En Windows con XAMPP: `C:/xampp/php/php.exe` y `C:/xampp/mysql/bin/mysql.exe`.

### Lo que necesita el servidor
- **PHP 8.1 o superior** con las extensiones `pdo_mysql`, `curl` y `mbstring` (XAMPP las trae).
- **MariaDB** (o MySQL).
- Un servidor web (Apache, Nginx…) que sirva **solo la carpeta `web/`**.
- Acceso desde el servidor a **Node-RED** (normalmente en el mismo equipo, puerto 1880).
- **HTTPS** (el túnel / subdominio). Imprescindible: por ahí viajan contraseñas.
- En `php.ini`: `session.gc_maxlifetime = 2592000` (30 días). La web ya lo pide al arrancar la sesión, pero en Debian/Ubuntu las sesiones viejas las borra una tarea del sistema que solo lee `php.ini`: sin esto, "Mantener la sesión iniciada" duraría 24 minutos.

### Paso 1 — Copiar los archivos
Copiar la carpeta del proyecto al servidor. **Al público solo se sirve `web/`**: las carpetas `database/`, `herramientas/` y `simulador/` **no** deben quedar accesibles desde internet (en Apache/Nginx, la raíz del sitio es `web/`).

### Paso 2 — Crear la base de datos (vacía)
```bash
mysql -u root -p < database/trasteros_schema.sql
```
⚠️ **NO** ejecutar `datos_prueba.sql` en una instalación real: borra todo y mete usuarios de prueba.

**Activar la purga automática** (RGPD: la política de privacidad promete borrar el historial de más de 1 año). El esquema crea un *evento* de MariaDB (`purga_diaria`, cada día a las 4:00), pero MariaDB solo ejecuta eventos si su "programador" está encendido. En la configuración de MariaDB (Debian/Ubuntu: `/etc/mysql/mariadb.conf.d/50-server.cnf`; XAMPP: `C:\xampp\mysql\bin\my.ini`), debajo de `[mysqld]`:
```ini
event_scheduler = ON
```
Reiniciar MariaDB y comprobar:
```sql
SELECT @@event_scheduler;          -- debe decir ON
SHOW EVENTS FROM trasteros;        -- debe salir purga_diaria
CALL trasteros.purgar_datos_antiguos();   -- lanzarla a mano (no pasa nada si no hay nada viejo)
```

### Paso 3 — Crear el usuario de MariaDB que usa la web
1. Generar una contraseña aleatoria:
   ```bash
   php -r "echo bin2hex(random_bytes(12));"
   ```
2. Abrir `database/crear_usuario_bd.sql` y cambiar `CAMBIA_ESTA_CONTRASEÑA` (aparece **dos** veces) por esa contraseña.
3. Ejecutarlo:
   ```bash
   mysql -u root -p < database/crear_usuario_bd.sql
   ```

### Paso 4 — Crear `config.php`
1. Copiar `web/includes/config.ejemplo.php` como `web/includes/config.php`.
2. Rellenar:

| Dato | Qué poner |
|---|---|
| `BD_PASSWORD` | La contraseña del paso 3 |
| `NODERED_URL` | Dónde está Node-RED **visto desde el servidor**. Si están en el mismo equipo: `http://127.0.0.1:1880` |
| `NODERED_TOKEN` | El token que pide Node-RED para abrir (el mismo que tiene configurado el flujo). Ver [sección 2](#2-conectar-con-node-red) |
| `SMTP_SERVIDOR`, `SMTP_USUARIO`, `SMTP_PASSWORD` | El correo de la empresa, para enviar el código de "¿La has olvidado?". Se rellena con el empresario: ver [sección 11](#11-correo-de-la-empresa-día-de-la-instalación). Mientras esté vacío, el correo no se envía (modo prueba) |
| `PROXY_IPS`, `PROXY_CABECERA` | Solo si la web va detrás de un **túnel** (Cloudflare Tunnel…): `PROXY_IPS` = IP desde la que conecta el túnel (si `cloudflared` corre en el mismo servidor: `['127.0.0.1', '::1']`). Así se sabe la IP **real** de cada visitante (límite de login por IP e historial). Sin túnel: `[]`. Ver `SEGURIDAD.md` apartado 4.1 |

`config.php` tiene contraseñas: **nunca** se sube a git (ya está en `.gitignore`).

### Paso 5 — Crear la cuenta del empresario (admin)
Los admins no se pueden crear desde la web (por seguridad). Se crean con:
```bash
php herramientas/crear_admin.php "Nombre del empresario" email@empresa.com "contraseña-de-8-o-más"
```

### Paso 6 — Comprobar la conexión con Node-RED
```bash
php herramientas/probar_nodered.php
```
Comprueba la configuración, que Node-RED responde, el formato de la respuesta y (cuando ya haya trasteros) que cada trastero existe en Node-RED. Dice exactamente qué falla. Ver [sección 3](#3-si-algo-no-funciona).

### Paso 7 — Dar de alta los trasteros
Entrar en la web con el admin → **Trasteros** → **+ Añadir trastero**. En **"Nº en Node-RED"** poner el `id` de esa puerta en Node-RED (el mismo número que sale en `GET /api/puertas`).

Después, volver a ejecutar `php herramientas/probar_nodered.php`: el punto 3 debe salir todo en verde.

### Paso 8 — Probar una apertura real
1. Admin → **Usuarios** → crear un cliente de prueba.
2. Admin → **Permisos** → asignarle un trastero.
3. Entrar como ese cliente (mejor desde el móvil) y **mantener pulsado** el botón.
4. Comprobar en Admin → **Historial** que aparece como **Abierta** (resultado `ok`).

También se puede probar el token directamente (⚠️ **abre la puerta de verdad**):
```bash
php herramientas/probar_nodered.php --abrir=1
```

---

## 2. Conectar con Node-RED

```
Navegador ──▶ api/abrir.php ──▶ Node-RED ──▶ PLC S7-1200
 (inicio.js)   comprueba todo     (puente)     (DB_Puertas)
               y guarda en accesos
```

- El navegador **nunca** habla con Node-RED: siempre pasa por `web/api/`. Solo el servidor conoce la dirección y el token.
- El **único** archivo que habla con Node-RED es `web/includes/nodered.php`. Si algún día cambia la API de Node-RED, solo hay que tocar ese archivo.

### Lo que la web espera de Node-RED

Es **la misma API que usaba la web anterior** (Next.js, `INTEGRACION.md`), así que el flujo de Node-RED que ya funcionaba con ella no hay que cambiarlo.

**1. `GET {NODERED_URL}/api/puertas`** → lista con el estado de cada puerta:
```json
[
  { "id": 1, "name": "Puerta 1", "state": "Cerrada", "fault": false, "lastUpdate": "2026-09-21T10:00:00.000Z" },
  { "id": 2, "name": "Puerta 2", "state": "Abierta", "fault": false, "lastUpdate": "2026-09-21T10:00:00.000Z" }
]
```
La web usa `id`, `state` (`"Cerrada"` | `"Abierta"` | `"Abriendo"` | `"Desconocida"`) y `fault`. El resto de campos se ignoran.

**2. `POST {NODERED_URL}/api/puerta/{id}/abrir`** con la cabecera `Authorization: Bearer {NODERED_TOKEN}` → responde `{"ok": true}`.
Node-RED pone `Cmd_Abrir` en el PLC; el pulso lo temporiza el PLC.

### Dónde encontrar el token
En la web anterior se ponía al compilarla (`NEXT_PUBLIC_API_TOKEN=... npm run build`). El valor está **en el flujo de Node-RED**: buscar el nodo (normalmente un *function* o *switch*) que va después del *http in* `POST /api/puerta/:id/abrir` y comprueba la cabecera `Authorization`.

💡 **Recomendado:** como en la web anterior el token iba dentro de la página (cualquiera podía verlo), conviene **cambiarlo por uno nuevo** en Node-RED y en `config.php`:
```bash
php -r "echo bin2hex(random_bytes(16));"
```

### Cómo se relacionan los trasteros con las puertas
Cada trastero de la BD tiene un **"Nº en Node-RED"** (columna `puertas.plc_id`) que es el `{id}` de esa puerta en Node-RED. Ejemplo: si el *Trastero 28* es la puerta 5 de `DB_Puertas`, su Nº en Node-RED es `5`.

### Qué se ve en la web
- **Cliente:** el estado se actualiza cada 3 s. Para abrir hay que **mantener pulsado 1 segundo** (así no se abre por un toque sin querer). Estados: *Cerrada* → *Abriendo…* → *Abierta* → *Cerrada*. Si el PLC no responde: *Sin conexión* y el botón desactivado.
- **Admin:** el **Dashboard** y **Estado de red y PLC** muestran el estado real y si Node-RED responde.
- **Historial:** cada intento queda guardado: `ok`, `denegado` (sin permiso / suspendido / trastero de baja), `caducado` o `error_plc` (Node-RED no respondió).

---

## 3. Si algo no funciona

Lo primero, siempre: `php herramientas/probar_nodered.php` y mirar Admin → **Estado de red y PLC**.

| Síntoma | Causa probable | Solución |
|---|---|---|
| La web dice *"Ahora mismo no se puede acceder al sistema"* | No conecta con la BD | Revisar `BD_*` en `config.php` y que MariaDB esté arrancado. El error exacto está en el log de PHP |
| Todos los trasteros en **"Sin conexión"** | La web no llega a Node-RED | `NODERED_URL` mal (IP o puerto), Node-RED parado, o un cortafuegos entre el servidor y Node-RED |
| Un trastero en **"Sin datos"** y los demás bien | Su "Nº en Node-RED" no existe en Node-RED | Admin → Trasteros → Editar → poner el `id` correcto |
| Se ve el estado bien, pero al abrir sale *"La instalación no responde"* y en el historial `error_plc` | **El token** no coincide | `NODERED_TOKEN` en `config.php` = el del flujo de Node-RED. `probar_nodered.php --abrir=ID` lo confirma (código 401/403) |
| Al abrir sale *"No tienes permiso…"* | El cliente no tiene ese trastero asignado | Admin → Permisos → Asignar |
| Al abrir sale *"Tu permiso ha caducado"* | `fecha_fin` ya pasó | Admin → Permisos → Renovar |
| Al enviar un formulario: *"La petición no es válida"* | Token CSRF caducado (página abierta mucho rato) | Recargar la página y repetir |
| No se puede entrar con el email y la contraseña correctos | El navegador autorrellena otro email | Borrar el campo (Ctrl+A, Supr) y escribirlo a mano |
| No entra por HTTPS / la sesión se pierde | Cookies | Servir siempre por HTTPS (con HTTPS, la cookie se marca `Secure` sola) |

**Los errores técnicos no se enseñan al usuario** (por seguridad): van al **log de errores de PHP** del servidor (en XAMPP: `C:/xampp/php/logs/php_error_log`; con `php -S` en local, salen en la propia terminal del servidor). Ahí aparece, por ejemplo, `Node-RED POST /api/puerta/5/abrir falló: código 401`.

---

## 4. Desarrollo en local (XAMPP)

1. **MariaDB:** panel de control de XAMPP → **Start** en *MySQL*.
2. **Servidor PHP** (terminal de VS Code, desde `TRASTEROS_WEB`):
   ```bash
   C:/xampp/php/php.exe -S localhost:8000 -t web
   ```
3. **Node-RED simulado** (en **otra** terminal, desde `TRASTEROS_WEB`):
   ```bash
   C:/xampp/php/php.exe -S 127.0.0.1:1880 simulador/nodered_simulado.php
   ```
   - Responde igual que el Node-RED real. Al abrir: *Abriendo* (2 s) → *Abierta* (6 s) → *Cerrada*.
   - Para simular que el PLC no responde: crear un archivo vacío `simulador/APAGADO` (borrarlo para volver).
   - Para probar con un Node-RED real en vez del simulador: parar el simulador (usan el mismo puerto) y poner su URL y token en `config.php`.
4. **Navegador:** `http://localhost:8000` ← con el `:8000`

### Enseñar la demo por internet (túnel temporal de Cloudflare)

Para que alguien la vea desde su móvil **sin montar ningún servidor**. La web sigue funcionando en este PC; `cloudflared` crea un túnel y da una dirección pública con HTTPS (`https://palabras-aleatorias.trycloudflare.com`).

1. Tener arrancados **MySQL** (XAMPP), **la web** (paso 2) y **el simulador** (paso 3).
2. En **otra** terminal, desde `TRASTEROS_WEB`:
   ```bash
   "C:/Program Files (x86)/cloudflared/cloudflared.exe" tunnel --url http://localhost:8000
   ```
3. Copiar la dirección que sale en un recuadro (`https://….trycloudflare.com`) y mandarla.

- Funciona **mientras las 4 cosas sigan abiertas y el PC encendido** (que no se suspenda).
- **Cada vez que se arranca, la dirección es distinta.**
- Solo para demos: con los usuarios de prueba (`1234`), cualquiera con el enlace podría entrar. Para dejar los datos limpios después: `datos_prueba.sql`.
- `cloudflared` se instaló con `winget install Cloudflare.cloudflared`.

### Usuarios de prueba (contraseña de todos: `1234`)

| Email | Rol | Situación |
|---|---|---|
| `dani@gmail.com` | **admin** | El empresario → va al panel |
| `javi@gmail.com` | usuario | Trasteros 15 (hasta abr-2027) y 28 |
| `lucia@gmail.com` | usuario | Trastero 05 |
| `pedro@gmail.com` | usuario | Trastero 31 (su permiso del 03 está **caducado**) |
| `ana@gmail.com` | usuario | **Suspendida** → no puede entrar |

### Volver a los datos de prueba limpios
```bash
C:/xampp/mysql/bin/mysql.exe -u root < database/datos_prueba.sql
```
⚠️ Vacía todas las tablas. **Solo en desarrollo**, nunca en una instalación real.

---

## 5. Organización de carpetas

```
TRASTEROS_WEB/
├── README.md                → este archivo
├── CLAUDE.md                → instrucciones de trabajo y decisiones
├── database/                → SQL de la BD (NO se publica: fuera de web/ a propósito)
│   ├── trasteros_schema.sql → ESTRUCTURA: crea la BD, sus tablas y la purga diaria (evento)
│   ├── crear_usuario_bd.sql → usuario de MariaDB de la web (instalación)
│   └── datos_prueba.sql     → datos de prueba (⚠️ SOLO desarrollo)
├── herramientas/            → se usan desde la TERMINAL (NO se publican)
│   ├── crear_admin.php      → crear la cuenta del empresario
│   ├── probar_nodered.php   → comprobar la conexión con Node-RED y decir qué falla
│   └── probar_correo.php    → comprobar que la web envía correos
├── simulador/               → SOLO desarrollo (NO se publica)
│   └── nodered_simulado.php → Node-RED "de mentira" para probar sin PLC
└── web/                     → LA WEB (lo único que se sirve)
    ├── index.php            → LOGIN. Lee la tabla usuarios y redirige según el rol
    ├── recuperar.php        → "¿La has olvidado?": código por correo y contraseña nueva
    ├── legal.php            → aviso legal, privacidad y cookies (pública)
    ├── logout.php           → cierra la sesión y vuelve al login
    │
    ├── usuario/             → páginas del CLIENTE (menú lateral)
    │   ├── index.php        → Inicio: sus trasteros con el botón de abrir + último comunicado
    │   ├── trasteros.php    → Mis trasteros: todos, con fechas y si están caducados
    │   ├── historial.php    → sus intentos de apertura
    │   ├── comunicados.php  → avisos publicados de la empresa
    │   ├── normas.php       → horarios y normas (texto fijo)
    │   ├── soporte.php      → datos de contacto (texto fijo)
    │   └── perfil.php       → sus datos + cambiar contraseña
    │
    ├── admin/               → páginas del EMPRESARIO (solo rol admin)
    │   ├── index.php        → Dashboard: resumen, usuarios, estado real de los trasteros
    │   ├── usuarios.php     → añadir, editar, suspender/reactivar y anonimizar (RGPD) clientes
    │   ├── trasteros.php    → añadir, editar, dar de baja trasteros (con su Nº en Node-RED)
    │   ├── permisos.php     → asignar trasteros con fechas, renovar, quitar
    │   ├── historial.php    → todos los intentos de apertura (con filtro)
    │   ├── comunicados.php  → escribir, editar, archivar avisos
    │   ├── actividad.php    → últimos 7 días + hueco para Grafana
    │   ├── red.php          → estado de Node-RED/PLC y de cada cerradura
    │   └── ajustes.php      → mi cuenta (cambiar contraseña) + datos de la instalación
    │
    ├── api/                 → lo llama el JavaScript; responde JSON
    │   ├── estado.php       → estado real de los trasteros del usuario (pregunta a Node-RED)
    │   └── abrir.php        → abrir: comprueba todo → Node-RED → guarda en accesos
    │
    ├── includes/            → trozos de PHP que usan varias páginas
    │   ├── config.php           → BD y Node-RED (⚠️ contraseñas, fuera de git)
    │   ├── config.ejemplo.php   → plantilla de config.php (sí va a git)
    │   ├── nodered.php          → el ÚNICO que habla con Node-RED
    │   ├── sesion.php           → sesión con cookie segura (HttpOnly, SameSite)
    │   ├── csrf.php             → token CSRF de los formularios
    │   ├── funciones.php        → fechas, mensajes, cambiar contraseña…
    │   ├── solo_admin.php / admin_cabecera.php / admin_pie.php       → común del panel
    │   ├── solo_usuario.php / usuario_cabecera.php / usuario_pie.php → común del cliente
    │   ├── pie_legal.php        → pie «© año Empresa · Aviso legal · Privacidad · Cookies»
    │   └── header.php, footer.php → (vacíos desde el principio; ya no se usan)
    │
    └── assets/
        ├── css/  base.css (común) · login.css · legal.css · inicio.css (cliente) · admin.css (panel)
        ├── js/   inicio.js (cliente: abrir, menú, ventanas, saludo) · admin.js (panel: ventanas, buscadores)
        │         tema.js (modo claro/oscuro, en todas las páginas)
        ├── fonts/ Plus Jakarta Sans (.woff2 + licencia OFL.txt): alojada aquí, no en Google Fonts
        └── img/  producto.svg (imagen de prueba del login)
```

### Cómo es una página del admin
```php
require_once __DIR__ . '/../includes/solo_admin.php';   // 1. ¿es admin? si no, fuera
require      __DIR__ . '/../includes/config.php';       // 2. conectar a la BD ($pdo)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {             // 3. acciones de los formularios
    csrf_comprobar();  /* validar → guardar → */  mensaje_guardar('ok', '…');  volver_a('pagina.php');
}

$datos = $pdo->query('SELECT ...')->fetchAll();          // 4. sus consultas

$titulo = 'Usuarios';  $pagina_activa = 'usuarios';      // 5. cabecera común
require __DIR__ . '/../includes/admin_cabecera.php';
?>
    ... contenido de la página ...
<?php require __DIR__ . '/../includes/admin_pie.php'; ?> // 6. pie común
```

---

## 6. Base de datos

```
 usuarios ──1───N── permisos ──N───1── puertas
    │                                     │
    │1                                    │1
    N                                     N
    └──────────── accesos ────────────────┘
 usuarios ──1───N── comunicados   (autor)
```

| Tabla | Qué guarda | Columnas clave |
|---|---|---|
| `usuarios` | Empresario y clientes | email (único), password_hash, rol (`admin`/`usuario`), activo, ultimo_acceso, ultimo_comunicado_visto (para la campana), recuperar_codigo · recuperar_caduca · recuperar_intentos (para "¿La has olvidado?"), anonimizado_en (derecho de supresión) |
| `puertas` | Los trasteros | nombre, ubicacion, plc_id (**Nº en Node-RED**), activa |
| `permisos` | Qué cliente tiene qué trastero | usuario_id, puerta_id, fecha_inicio, fecha_fin (vacía = indefinido) |
| `accesos` | Historial de aperturas | usuario_id, puerta_id, fecha, resultado (ok/denegado/caducado/error_plc), ip |
| `comunicados` | Avisos de la empresa | titulo, texto, activo, autor_id |
| `bloqueos_login` | Fallos de login por email (para bloquear) | email (clave), fallos, ultimo_fallo |
| `bloqueos_ip` | Fallos de login por IP (contra probar una contraseña en muchas cuentas) | ip (clave), fallos, ultimo_fallo |
| `peticiones_recuperar` | Uso de "¿La has olvidado?" por IP (máx. 10 en 15 min) | ip (clave), peticiones, ultima |
| `empresa` | Ficha de la empresa (**una sola fila**, `id = 1`) | nombre, razon_social, cif, domicilio, registro (solo por BD), telefono, email, horario, normas (estos 4 desde Admin → Ajustes) |

**Reglas:**
- Nunca se borra nada: "eliminar" = `activo = 0` (para no perder el historial).
- Un cliente puede abrir un trastero si: él está activo + el trastero está activo + su permiso no ha caducado.
- El estado abierta/cerrada **no** se guarda: se pregunta en directo a Node-RED.

**Usuarios de MariaDB:** `root` solo para administrar a mano (la web **nunca** lo usa) · `trasteros_web` el de la web (leer, añadir, modificar; **no** borrar).

**Ver la BD de forma visual (local):** arrancar *Apache* en XAMPP → `http://localhost/phpmyadmin` → `trasteros` (pestaña *Diseñador* para ver las relaciones).

---

## 7. Seguridad

- [x] Contraseñas con `password_hash` / `password_verify` (nunca en texto). Mínimo 8 caracteres para las nuevas.
- [x] Consultas con **sentencias preparadas** (probado contra inyección SQL).
- [x] `session_regenerate_id()` al entrar; cookies `HttpOnly` + `SameSite=Lax` (+ `Secure` automático con HTTPS); logout que destruye sesión y cookie.
- [x] Token **CSRF** en todos los formularios (login incluido) y en `api/abrir.php`.
- [x] `htmlspecialchars()` en todo lo que se pinta; validación en el servidor de todo lo que llega.
- [x] `usuario/` y `admin/` protegidos; un cliente no puede entrar en `admin/` escribiendo la URL. Los admins solo se crean por terminal.
- [x] Si el admin suspende a un usuario, se le echa en su siguiente clic (y no puede abrir).
- [x] Abrir: solo POST; el servidor comprueba usuario activo, trastero activo y permiso vigente; **cada intento queda en `accesos`**.
- [x] El token de Node-RED solo lo conoce el servidor (en la web anterior iba dentro de la página).
- [x] Usuario de BD con permisos mínimos; credenciales fuera de git.
- [x] **"¿La has olvidado?"** (`recuperar.php`): código aleatorio de 6 cifras, nuevo cada vez, guardado con hash; caduca en 15 min y es de un solo uso; máx. 5 fallos; 1 minuto entre peticiones; mismo mensaje exista o no el email.
- [x] **Bloqueo del login** (tabla `bloqueos_login`): 5 fallos seguidos con un email → bloqueado 15 min (ni siquiera se mira la contraseña). Funciona igual exista el email o no. Al bloquearse se avisa por correo al dueño de la cuenta (una vez por bloqueo). Se desbloquea solo, al entrar bien o al recuperar la contraseña.
- [x] **Sesión**: caduca tras 2 h sin usar la web (y al cerrar el navegador); con "Mantener la sesión iniciada", 30 días (`includes/sesion.php`).
- [x] **Límite por IP** (tabla `bloqueos_ip`): 20 fallos en 15 min desde una IP → esa IP no puede intentar entrar 15 min. La IP real detrás del túnel sale de `ip_cliente()`, que solo se cree la cabecera del túnel si la conexión viene de `PROXY_IPS` (`config.php`).

---

## 8. Estado y lo que falta

### ✅ Hecho
- Login real, con redirección por rol.
- **Cliente:** todas las páginas; abrir sus trasteros (mantener pulsado) con estado en directo; cambiar contraseña.
- **Admin:** todas las páginas, versión móvil, y gestión completa: usuarios, trasteros, permisos con fechas, comunicados, contraseña, buscadores.
- **Conexión con Node-RED** (misma API que la web anterior), probada con el simulador en todos los casos.
- Herramientas de instalación: `crear_admin.php`, `probar_nodered.php`, `crear_usuario_bd.sql`.

### ⏳ Falta
1. **Probar con el Node-RED real** (pasos 6–8 de la instalación).
2. **Grafana** embebido en Actividad → pasos en la [sección 10](#10-grafana-gráficas-de-actividad).
3. **Probar el envío real de correo** con la cuenta de la empresa (`php herramientas/probar_correo.php`, [sección 11](#11-correo-de-la-empresa-día-de-la-instalación)).
4. **Seguridad**: ver `SEGURIDAD.md` (qué está hecho, qué falta y por qué).
5. **Textos legales** — hecha la página `legal.php` (aviso legal, privacidad y cookies). Fuente ya alojada en la web (`assets/fonts/`, sin Google Fonts). Historial a 1 año: purga automática con un evento de MariaDB (paso 2 de la instalación: `event_scheduler = ON`). Derecho de supresión: botón **Anonimizar** en Admin → Usuarios (solo a suspendidos). Falta: exportar los datos de un usuario si los pide (hoy, a mano). ⚠️ Los textos son una **plantilla**: que los revise el asesor de cada empresa antes de entregar.

### ✅ Detalles hechos
- **Campana de notificaciones** del cliente: cuenta los comunicados que aún no ha visto (los que tienen un `id` mayor que `usuarios.ultimo_comunicado_visto`). Al abrir *Comunicados* se marcan como leídos. El aviso de la portada solo sale mientras haya alguno sin leer.
- **Saludo según la hora** (JS, hora del móvil): 06–14 *Buenos días*, 14–22 *Buenas tardes*, 22–06 *Buenas noches*.
- **"Mantener la sesión iniciada"**: 30 días en vez de hasta cerrar el navegador; si ya hay sesión, la web entra directa sin pasar por el login.
- **Recuperar la contraseña** por email: `recuperar.php` (2 pasos) + `includes/correo.php` (envío SMTP con cURL, sin librerías) + `herramientas/probar_correo.php`.
- **Datos de la empresa en la BD** (tabla `empresa`): el login, *Soporte* y *Normas* los leen de ahí; el admin edita contacto y normas en Ajustes.
- **Iconos en los menús** (cliente y admin): función `icono()` en `funciones.php`; cada enlace del array del menú lleva el nombre de su icono.
- **Página legal** (`legal.php`, pública): aviso legal (LSSI), política de privacidad (RGPD: qué datos, para qué, base legal, plazos, derechos) y cookies (solo la de sesión y la preferencia de tema → no hace falta banner). Enlazada desde el login y `recuperar.php`, y en el **pie de todas las páginas** del cliente y del admin (`includes/pie_legal.php`: © año + empresa + los tres enlaces). Los datos del titular salen de la tabla `empresa`.
- **Modo oscuro** con botón luna/sol en el cliente y en el admin (el login lo respeta). Se recuerda en ese navegador; si nunca se ha elegido, usa el del sistema.

### 🎨 Para pulir
- Los datos de cada empresa (nombre, contacto, normas, foto) **no** se pulen aquí: se cambian en cada instalación, ver [sección 9](#9-personalizar-para-cada-cliente).

---

## 9. Personalizar para cada cliente

> Los datos de la empresa **no van escritos en el código**: la web los lee de la tabla `empresa` (una sola fila, `id = 1`). Así la empresa no depende de nosotros para cambiar un teléfono o una norma.

### Lo que ponemos NOSOTROS al instalar
**Nombre de la empresa** (sale en el login). A propósito, **no** se puede cambiar desde la web. Con `mysql -u root -p`:
```sql
UPDATE trasteros.empresa SET nombre = 'Trasteros García S.L.' WHERE id = 1;
```
⚠️ En Windows, escribir tildes o ñ directamente en la consola las estropea. Si el nombre lleva, meterlo en un archivo `.sql` (guardado en UTF-8, que empiece por `SET NAMES utf8mb4;`) y ejecutarlo con `mysql -u root -p < archivo.sql`.

**Datos legales del titular** (salen en `legal.php`: aviso legal y privacidad). Tampoco se cambian desde la web. Si falta alguno, la página pone *(pendiente de completar)* en naranja:
```sql
SET NAMES utf8mb4;
UPDATE trasteros.empresa SET
    razon_social = 'Trasteros García S.L.',
    cif          = 'B12345678',
    domicilio    = 'Calle Mayor 10, 28001 Madrid',
    registro     = 'Inscrita en el Registro Mercantil de Madrid, tomo …, folio …, hoja …'   -- vacío '' si es autónomo
WHERE id = 1;
```
Después, **leer `legal.php` con el empresario** (y su asesor): es una plantilla, puede que su negocio necesite añadir algo (por ejemplo, cámaras de videovigilancia).

**Foto del producto (login):** poner la foto real en `web/assets/img/` (ej. `producto.jpg`) y cambiar `producto.svg` → `producto.jpg` en **dos** sitios: `web/index.php` (`<img>`) y `web/assets/css/login.css` (fondo difuminado). No se sube desde la web.

### Lo que rellena LA EMPRESA desde la web (como admin)
| Qué | Dónde | Dónde se ve |
|---|---|---|
| Teléfono, email y horario de atención | Admin → **Ajustes** → Datos de la empresa | Página *Soporte* y enlace "Contacta con soporte" del login (teléfono si hay; si no, email; si no hay ninguno, el enlace no sale) |
| Normas de la instalación (una por línea) | Admin → **Ajustes** → Datos de la empresa | Página *Horarios y normas* |
| Comunicados | Admin → Comunicados | Portada del cliente y campana |
| Trasteros, clientes y permisos | Admin → Trasteros / Usuarios / Permisos | — |
| Un cliente pide que se borren sus datos (derecho de supresión) | Admin → Usuarios: primero **Suspender**, luego **Anonimizar**. Es irreversible: se borran nombre, email, contraseña y las IPs de su historial; las aperturas quedan como "Usuario eliminado". Hay que responderle en **1 mes** como máximo | — |

Lo que esté vacío sale como "Sin indicar". 💡 Al entregarla, se puede rellenar Ajustes con el empresario la primera vez.

**Comprobar al acabar:** entrar como cliente y repasar *Soporte* y *Horarios y normas*; cerrar sesión y mirar el login en PC y en móvil.

---

## 10. Grafana (gráficas de actividad)

> Grafana lee la tabla `accesos` y dibuja gráficas (aperturas por hora, por cliente, fallos…). Esas gráficas se meten dentro del panel admin, en **Actividad** y en el **Dashboard**, con un `<iframe>`.
> Se monta **una vez por instalación**, en el mismo servidor que la web.

### Paso 1 — Instalar Grafana
Descargar Grafana OSS (gratuito) desde grafana.com e instalarlo en el servidor. Por defecto escucha en el puerto **3000** (`http://localhost:3000`, usuario `admin` / `admin`, pide cambiar la contraseña al entrar la primera vez).

### Paso 2 — Usuario de BD de solo lectura `grafana_ro`
Grafana **solo lee**, y solo lo que necesita: **nunca** la columna `password_hash`. Por eso de `usuarios` se dan permisos solo sobre `id` y `nombre`. Generar una contraseña (`php -r "echo bin2hex(random_bytes(12));"`) y ejecutar con `mysql -u root -p`:

```sql
CREATE USER IF NOT EXISTS 'grafana_ro'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASEÑA';
GRANT SELECT ON trasteros.accesos TO 'grafana_ro'@'localhost';
GRANT SELECT ON trasteros.puertas TO 'grafana_ro'@'localhost';
GRANT SELECT (id, nombre) ON trasteros.usuarios TO 'grafana_ro'@'localhost';
FLUSH PRIVILEGES;
```

### Paso 3 — Conectar Grafana con la BD
Grafana → *Connections* → *Data sources* → *Add* → **MySQL** (sirve para MariaDB):
- Host: `127.0.0.1:3306` · Database: `trasteros` · User: `grafana_ro` + su contraseña.
- *Save & test* → debe salir en verde.

### Paso 4 — Crear el dashboard
Crear un dashboard **"Trasteros"** con estos paneles (cada uno: *Add visualization* → la fuente MySQL → *Code* → pegar la consulta):

**Aperturas por hora** (gráfica de barras o líneas):
```sql
SELECT $__timeGroupAlias(fecha, 1h), COUNT(*) AS aperturas
FROM accesos
WHERE $__timeFilter(fecha) AND resultado = 'ok'
GROUP BY 1 ORDER BY 1
```

**Intentos por resultado** (ok / denegado / caducado / error_plc):
```sql
SELECT $__timeGroupAlias(fecha, 1h), resultado AS metric, COUNT(*) AS value
FROM accesos
WHERE $__timeFilter(fecha)
GROUP BY 1, resultado ORDER BY 1
```

**Accesos por cliente** (barras):
```sql
SELECT u.nombre, COUNT(*) AS accesos
FROM accesos a JOIN usuarios u ON u.id = a.usuario_id
WHERE $__timeFilter(a.fecha) AND a.resultado = 'ok'
GROUP BY u.nombre ORDER BY accesos DESC LIMIT 10
```

**Accesos por trastero** (barras):
```sql
SELECT p.nombre, COUNT(*) AS accesos
FROM accesos a JOIN puertas p ON p.id = a.puerta_id
WHERE $__timeFilter(a.fecha) AND a.resultado = 'ok'
GROUP BY p.nombre ORDER BY accesos DESC LIMIT 10
```

`$__timeFilter` y `$__timeGroupAlias` son de Grafana: aplican el rango de fechas que se elija arriba a la derecha ("últimos 7 días"…).

### Paso 5 — Permitir meterlo en la web
En el archivo de configuración de Grafana (`grafana.ini` o `custom.ini`), sección `[security]`:
```ini
allow_embedding = true
```
Reiniciar Grafana después.

### Paso 6 — Decidir cómo se accede (⚠️ hablarlo antes de montarlo)
El `<iframe>` lo carga **el navegador del admin**, no el servidor. Así que Grafana tiene que ser accesible desde donde esté el admin. Opciones:

| Opción | Cómo | Pega |
|---|---|---|
| **A. Solo en la red local** | No se publica en el túnel | Las gráficas solo se ven desde dentro de la instalación |
| **B. Subdominio propio con login de Grafana** | Publicar `grafana.subdominio…` por el túnel | El admin tiene que iniciar sesión también en Grafana |
| **C. Subdominio con acceso anónimo de solo lectura** | `[auth.anonymous] enabled = true`, rol `Viewer` | Cualquiera con la dirección ve las gráficas (no los datos sensibles, pero sí nombres de clientes) |

Mientras no se decida, el panel de Actividad ya muestra los últimos 7 días sacados directamente de la BD (sin Grafana).

### Paso 7 — Meter el panel en la web
En Grafana: abrir el panel → menú del panel → *Share* → *Embed* → copiar la dirección (`…/d-solo/…`). Sustituir el hueco `[Aquí irán los paneles de Grafana…]` en `web/admin/actividad.php` (y el de `web/admin/index.php`) por:
```html
<iframe src="DIRECCIÓN_COPIADA&theme=light" width="100%" height="300" frameborder="0"></iframe>
```
💡 Lo ideal es guardar la dirección de Grafana en `config.php` (como `NODERED_URL`) para no escribirla a mano en cada página.

---

## 11. Correo de la empresa (día de la instalación)

> La web envía **un solo tipo de correo**: el código de *"¿La has olvidado?"*. Sale **desde el correo de la empresa** (ej. `soporte@trasterosgarcia.es`) con su nombre como remitente, así el cliente lo reconoce y, si contesta, le llega a la empresa.
> Sin librerías: lo envía `web/includes/correo.php` con cURL. Solo hace falta que la empresa tenga un correo y cree una **contraseña de aplicación**.

### Lo que hay que pedir al empresario
1. **Su correo** (mejor el mismo que pondrá como email de soporte en Admin → Ajustes).
2. Que cree una **contraseña de aplicación** de ese correo (**no** su contraseña normal). Es una clave que solo sirve para enviar correos desde un programa y se puede borrar cuando quiera.

| Si su correo es… | Cómo sacar la contraseña de aplicación | `SMTP_SERVIDOR` |
|---|---|---|
| **Gmail** o **Google Workspace** | Cuenta de Google → *Seguridad* → activar *Verificación en dos pasos* → *Contraseñas de aplicaciones* → crear una ("Trasteros") → copiar las 16 letras | `smtps://smtp.gmail.com:465` |
| **Correo del hosting** (IONOS, Hostinger, Dinahosting…) | Normalmente vale la contraseña del buzón; los datos del servidor están en el panel del hosting (apartado *Correo* → *Configuración SMTP*) | `smtps://smtp.SU-HOSTING.com:465` |
| **Outlook / Microsoft 365** | ⚠️ Viene **desactivado**. Su administrador de Microsoft 365 tiene que activar *SMTP autenticado* para ese buzón. Si no puede, usar otro correo | `smtp://smtp.office365.com:587` |

### Lo que se pone en `web/includes/config.php`
```php
define('SMTP_SERVIDOR', 'smtps://smtp.gmail.com:465');   // de la tabla de arriba
define('SMTP_USUARIO',  'soporte@trasterosgarcia.es');   // su correo
define('SMTP_PASSWORD', 'abcdabcdabcdabcd');             // la contraseña de aplicación (sin espacios)
```

### Comprobarlo (siempre, antes de irse)
```bash
php herramientas/probar_correo.php un-email-tuyo@gmail.com
```
- `✔ Enviado` → mirar que ha llegado (y que **no** está en spam).
- `✘ NO se ha podido enviar` → justo encima sale el motivo. Lo típico: contraseña de aplicación mal copiada, `SMTP_USUARIO` distinto de la cuenta, o servidor/puerto equivocado.

Después, en la web: Admin → **Ajustes** → poner ese mismo correo como email de soporte.

### Si un día deja de funcionar
- Solo falla *"¿La has olvidado?"*; el resto de la web sigue igual.
- Mientras tanto, el admin puede poner una contraseña nueva al cliente desde **Usuarios**.
- Causa típica: el empresario cambió la contraseña de su correo o borró la contraseña de aplicación → crear otra y cambiar `SMTP_PASSWORD`.

### En local (desarrollo)
Con `SMTP_SERVIDOR` vacío no se envía nada: los correos se guardan en `simulador/correos.txt` (fuera de git) para leer el código desde ahí.
