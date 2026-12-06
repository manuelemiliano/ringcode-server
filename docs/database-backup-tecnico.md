# Database Backup — Documentación técnica

## 1. Propósito y alcance

`Database Backup` es una funcionalidad administrativa de Laravel para crear, consultar, restaurar y eliminar respaldos de MySQL/MariaDB y MongoDB. El diseño evita guardar el estado de los respaldos en las bases de datos que se están respaldando: tanto el manifiesto como los archivos de datos se almacenan en el disco Laravel `s3`, compatible con MinIO.

La solución está pensada para una instalación distribuida. Cualquier nodo de la aplicación puede consultar los mismos manifiestos y archivos porque todos utilizan el mismo almacenamiento de objetos. Los trabajos pesados no se ejecutan durante la petición HTTP: se encolan en Redis y son procesados por workers administrados por Laravel Horizon.

La funcionalidad permite:

- Respaldo total de las tablas SQL y colecciones MongoDB detectadas.
- Respaldo parcial seleccionando tablas SQL y/o colecciones MongoDB.
- Consulta de estado, fecha, identificador, registros, peso y componentes.
- Restauración de respaldos completados.
- Eliminación completa de un respaldo, incluyendo su manifiesto y componentes.
- Registro de la última restauración exitosa mediante `restored_at`.
- Control de acceso separado para consultar, crear, restaurar y eliminar.

## 2. Arquitectura general

```mermaid
flowchart LR
    U[Usuario administrador] --> UI[Vista Database Backup]
    UI -->|GET /database-backup| C[DatabaseBackupController]
    UI -->|POST crear| C
    UI -->|POST restaurar| C
    UI -->|DELETE eliminar| C

    C --> ACL[Auth + Gate + RBAC]
    C --> M[DatabaseBackupService]
    C --> Q[Redis / cola default]

    Q --> H[Laravel Horizon]
    H --> JC[CreateDatabaseBackup]
    H --> JR[RestoreDatabaseBackup]
    JC --> M
    JR --> M

    M --> S3[(MinIO / disco s3)]
    M --> SQL[(MySQL / MariaDB)]
    M --> MDB[(MongoDB)]
    M --> BIN[ mysqldump / mysql / mongodump / mongorestore ]

    S3 --> UI
```

### Principios de diseño

1. **MinIO es la fuente de verdad del estado del respaldo.** El listado lee `manifest.json` desde el prefijo configurado.
2. **Las bases respaldadas no almacenan el catálogo de respaldos.** Esto evita que un respaldo o una restauración comprometan los propios metadatos de gestión.
3. **Las operaciones largas son asíncronas.** La petición crea o programa la operación; el job ejecuta el proceso en segundo plano.
4. **Redis y Horizon son compartidos.** Todos los nodos deben apuntar al mismo Redis y los workers deben consumir la cola configurada.
5. **El acceso se divide por capacidad.** Ver, crear, restaurar y eliminar son permisos independientes.

## 3. Inventario de archivos

| Archivo | Responsabilidad |
|---|---|
| `app/Services/DatabaseBackupService.php` | Catálogo de fuentes, creación de manifiestos, ejecución de dumps, subida a MinIO, restauración, actualización de estados y eliminación de objetos. |
| `app/Http/Controllers/Admin/DatabaseBackupController.php` | Valida solicitudes, crea el manifiesto pendiente, despacha jobs, valida restauraciones y redirige con mensajes de resultado. |
| `app/Jobs/CreateDatabaseBackup.php` | Job de creación. Fuerza la conexión Redis y la cola configurada. |
| `app/Jobs/RestoreDatabaseBackup.php` | Job de restauración. Fuerza la conexión Redis y la cola configurada. |
| `config/database_backups.php` | Disco, prefijo de MinIO, timeout, binarios de cliente y conexión/cola de jobs. |
| `config/horizon.php` | Supervisores Horizon para Redis y la cola `default`, además de tiempos de espera y retención de métricas. |
| `routes/framework.php` | Rutas administrativas de consulta, creación, restauración y eliminación. |
| `resources/views/admin/backups/index.blade.php` | Pantalla completa: selección de fuentes, listado, estados, modales y acciones. |
| `app/View/Components/Backend/Sidebar.php` | Elemento `Database Backup` del menú lateral, visible con `backup.view`. |
| `database/seeders/DatabaseBackupPermissionsSeeder.php` | Crea/reutiliza los cuatro permisos y los asigna al rol `Super Admin` y al administrador. |
| `database/seeders/DatabaseSeeder.php` | Ejecuta el seeder específico junto con los seeders generales. |
| `tests/Feature/Security/DatabaseBackupRbacTest.php` | Comprueba que un usuario sin permiso no puede consultar, crear, restaurar ni eliminar. |

## 4. Rutas y autorización

Las rutas se registran dentro del grupo administrativo protegido por autenticación, sesión activa, expiración de contraseña, 2FA y auditoría.

| Método | Ruta lógica | Nombre | Permiso adicional |
|---|---|---|---|
| `GET` | `/database-backup` | `admin.backups.index` | `backup.view` |
| `POST` | `/database-backup` | `admin.backups.store` | `backup.create` |
| `POST` | `/database-backup/{backup}/restore` | `admin.backups.restore` | `backup.restore` + `password.confirm` |
| `DELETE` | `/database-backup/{backup}` | `admin.backups.destroy` | `backup.delete` + `password.confirm` |

Los identificadores de la URL de restauración y eliminación deben ser UUID válidos. La confirmación visual se realiza mediante modales nativas del framework; la confirmación de contraseña se mantiene como una barrera adicional para operaciones destructivas.

### Permisos

- `backup.view`: mostrar el menú y consultar la pantalla.
- `backup.create`: crear un respaldo total o parcial.
- `backup.restore`: programar una restauración.
- `backup.delete`: eliminar un respaldo y todos sus objetos en MinIO.

El seeder especializado busca al usuario `admin` y, si no existe, utiliza el usuario con `id=1`. En una instalación nueva se puede ejecutar el seeder global; para una instalación existente se puede ejecutar directamente:

```bash
php artisan db:seed --class=DatabaseBackupPermissionsSeeder
```

## 5. Configuración

Las variables funcionales son:

| Variable | Valor predeterminado | Uso |
|---|---:|---|
| `DATABASE_BACKUP_DISK` | `s3` | Disco Laravel usado para manifiestos y componentes. |
| `DATABASE_BACKUP_PREFIX` | `database-backups` | Prefijo común dentro del bucket MinIO. |
| `BACKUP_PROCESS_TIMEOUT` | `3600` | Tiempo máximo de comandos de dump/restauración, en segundos. |
| `BACKUP_MYSQL_DUMP_BINARY` | `mysqldump` | Binario para crear dumps SQL. |
| `BACKUP_MYSQL_BINARY` | `mysql` | Binario para restaurar SQL. |
| `BACKUP_MONGODB_DUMP_BINARY` | `mongodump` | Binario para crear archivos MongoDB. |
| `BACKUP_MONGODB_RESTORE_BINARY` | `mongorestore` | Binario para restaurar MongoDB. |
| `DATABASE_BACKUP_QUEUE_CONNECTION` | `redis` | Conexión de cola de los jobs. |
| `DATABASE_BACKUP_QUEUE` | `default` | Nombre de la cola. |

Las credenciales de MinIO, MySQL, MongoDB y Redis deben permanecer en secretos del entorno o en el mecanismo de configuración seguro de la infraestructura. No deben escribirse en esta documentación ni confirmarse en Git.

Para una instalación distribuida, todos los nodos deben compartir:

- El mismo bucket/prefijo de MinIO o un almacenamiento de objetos equivalente.
- La misma configuración de acceso al bucket.
- El mismo Redis para la cola y Horizon.
- Los binarios de cliente instalados en los nodos que ejecutan workers.
- Acceso de red a las bases de datos origen/destino.
- La misma configuración de zona horaria cuando se comparen fechas operativas.

## 6. Organización de objetos en MinIO

Cada respaldo utiliza una carpeta identificada por UUID:

```text
database-backups/
└── <uuid>/
    ├── manifest.json
    ├── database.sql
    ├── mongo-<coleccion-1>.archive.gz
    └── mongo-<coleccion-2>.archive.gz
```

El archivo `.keep` puede existir directamente bajo el prefijo para asegurar que el path lógico esté creado:

```text
database-backups/.keep
```

El manifiesto contiene, entre otros datos:

```json
{
  "id": "uuid-del-respaldo",
  "reference": "DB-A1B2C3D4",
  "status": "succeeded",
  "created_at": "2026-12-06T08:00:00.000000Z",
  "queued_at": "2026-12-06T08:00:01.000000Z",
  "started_at": "2026-12-06T08:00:03.000000Z",
  "completed_at": "2026-12-06T08:08:00.000000Z",
  "restored_at": "2026-12-06T09:00:00.000000Z",
  "selection": {
    "full": false,
    "sql_tables": ["clientes", "pedidos"],
    "mongo_collections": []
  },
  "components": [],
  "total_records": 0,
  "total_bytes": 0,
  "error": null
}
```

`reference` es una identificación corta para la interfaz. El UUID continúa siendo el identificador técnico y la carpeta física del respaldo.

## 7. Proceso de creación

```mermaid
sequenceDiagram
    actor A as Administrador
    participant UI as Vista
    participant C as Controller
    participant S as BackupService
    participant R as Redis
    participant H as Horizon
    participant O as MinIO
    participant DB as MySQL/MongoDB

    A->>UI: Selecciona respaldo total o fuentes
    UI->>C: POST /database-backup
    C->>C: Valida selección y permisos
    C->>S: createPendingManifest(UUID)
    S->>O: Escribe manifest.json con status=pending
    C->>R: Dispatch CreateDatabaseBackup
    C-->>UI: Redirige con tarea pendiente
    H->>R: Consume job
    H->>S: runCreate(UUID)
    S->>O: Cambia manifest a running
    S->>DB: Ejecuta mysqldump/mongodump
    DB-->>S: Archivos temporales y conteos
    S->>O: Sube database.sql y/o archive.gz
    S->>O: Actualiza componentes, bytes y registros
    S->>O: Escribe manifest status=succeeded
    UI->>O: Lee manifiestos al recargar
```

### Detalle de creación

1. El controlador genera un UUID.
2. Se escribe primero el manifiesto con estado `pending`.
3. Se encola `CreateDatabaseBackup` en Redis/`default`.
4. El worker cambia el estado a `running`.
5. El servicio normaliza la selección contra el catálogo actual.
6. SQL se genera con `mysqldump --single-transaction --quick --routines --triggers`.
7. MongoDB se genera por colección con `mongodump --archive --gzip`.
8. Cada archivo se sube a MinIO.
9. Se guardan bytes, registros, componentes, rutas y fechas.
10. El estado final es `succeeded` o `failed`.

Los archivos temporales se crean en `storage/app/backup-temp/<uuid>` y se eliminan al finalizar, incluso si el proceso falla.

## 8. Proceso de restauración

```mermaid
sequenceDiagram
    actor A as Administrador
    participant UI as Vista
    participant C as Controller
    participant R as Redis
    participant H as Horizon
    participant S as BackupService
    participant O as MinIO
    participant DB as Bases destino

    A->>UI: Abre modal y confirma restauración
    UI->>C: POST restore con confirmation=RESTORE
    C->>C: Verifica permiso, contraseña y estado válido
    C->>R: Dispatch RestoreDatabaseBackup
    C-->>UI: Redirige con estado programado
    H->>R: Consume job
    H->>S: runRestore(UUID)
    S->>O: Lee manifest y componentes
    S->>O: Cambia estado a restoring
    loop Por cada componente
        S->>O: Descarga a directorio temporal
        S->>DB: Ejecuta mysql o mongorestore
    end
    S->>O: Escribe status=restored y restored_at
    UI->>O: Muestra última restauración
```

Solo se aceptan respaldos con estado `succeeded` o `restored`. La restauración usa un lock distribuido `database-backup:restore:<id>` para impedir dos restauraciones simultáneas del mismo respaldo. Si falla, el estado pasa a `failed` y el error se conserva en el manifiesto.

## 9. Ciclo de vida de un respaldo

```mermaid
stateDiagram-v2
    [*] --> pending: Se crea manifest.json
    pending --> running: Horizon inicia CreateDatabaseBackup
    running --> succeeded: Todos los componentes suben correctamente
    running --> failed: Error de dump, catálogo o subida
    succeeded --> restoring: Horizon inicia RestoreDatabaseBackup
    restored --> restoring: Nueva restauración solicitada
    restoring --> restored: Restauración correcta
    restoring --> failed: Error de lectura o importación
    succeeded --> [*]: Eliminación autorizada
    restored --> [*]: Eliminación autorizada
    failed --> [*]: Eliminación autorizada
    pending --> [*]: Eliminación autorizada
    running --> [*]: Eliminación autorizada
    restoring --> [*]: Eliminación autorizada
```

| Estado | Significado |
|---|---|
| `pending` | Manifiesto creado y job esperando worker. |
| `running` | El job está generando componentes. |
| `succeeded` | El respaldo está completo y listo para restaurar. |
| `restoring` | Hay una restauración en curso. |
| `restored` | La última restauración terminó correctamente. |
| `failed` | La creación o restauración terminó con error. |

La eliminación está habilitada para cualquier estado y elimina todos los objetos del prefijo UUID, incluido `manifest.json`.

## 10. Casos de uso

### CU-01 — Crear respaldo total

**Actor:** administrador con `backup.create`.

**Precondiciones:** MinIO, Redis, Horizon, clientes de base de datos y permisos de lectura están disponibles.

**Flujo:** activar `Respaldo total de la base de datos`, enviar el formulario y comprobar que aparece `Pendiente / en cola`. Horizon procesa el job y la vista termina mostrando `Completado`.

**Resultado:** todas las fuentes detectadas se almacenan bajo un UUID en MinIO.

### CU-02 — Crear respaldo parcial

**Actor:** administrador con `backup.create`.

**Flujo:** seleccionar tablas SQL y/o colecciones MongoDB, enviar y esperar la finalización.

**Resultado:** el manifiesto contiene únicamente la selección normalizada y los archivos correspondientes.

### CU-03 — Restaurar

**Actor:** administrador con `backup.restore` y contraseña confirmada.

**Flujo:** abrir la modal, verificar identificador, fecha, peso y componentes, confirmar y observar el estado `Restaurando`; al finalizar, aparece `Restaurado` y `Última restauración`.

### CU-04 — Eliminar

**Actor:** administrador con `backup.delete` y contraseña confirmada.

**Flujo:** abrir la modal, verificar el respaldo y confirmar la eliminación.

**Resultado:** se eliminan todos los objetos de la carpeta UUID de MinIO. La operación es irreversible.

### CU-05 — Operación distribuida

**Actor:** equipo de infraestructura.

**Flujo:** configurar el mismo MinIO, Redis y variables de backup en todos los nodos; mantener Horizon activo en al menos un nodo trabajador.

**Resultado:** cualquier nodo puede consultar los manifiestos y cualquier worker autorizado puede procesar los jobs.

## 11. Integridad referencial y respaldos parciales

La selección parcial se realiza por tablas SQL y colecciones MongoDB. La Etapa 1 implementa un preflight de claves foráneas SQL antes de restaurar: identifica tablas padre faltantes, bloquea dependencias críticas y solicita confirmación explícita para advertencias. Las referencias lógicas entre colecciones MongoDB todavía no se analizan automáticamente.

Ejemplo:

```mermaid
flowchart LR
    C[clientes] --> P[pedidos]
    P --> D[detalle_pedidos]
    PR[productos] --> D
```

Si se respalda solo `detalle_pedidos`, pueden faltar `pedidos`, `clientes` y `productos`. La restauración puede:

- fallar por restricciones `FOREIGN KEY`;
- cargar datos sin sus padres;
- dejar referencias lógicas huérfanas;
- sobrescribir datos existentes sin reconstruir el contexto completo.

`mysqldump` puede controlar temporalmente la verificación de claves foráneas durante la importación, pero eso no crea los registros faltantes ni garantiza integridad final. En MongoDB no suele haber `FOREIGN KEY`, pero sí referencias lógicas entre documentos y colecciones.

### Mitigaciones actuales

- Preferir respaldo total para restauraciones de producción.
- Seleccionar tablas padre, hijas y catálogos relacionados como una unidad.
- Revisar el esquema antes de un respaldo parcial.
- Probar la restauración en un ambiente aislado.
- Verificar conteos, claves y consultas funcionales después de restaurar.
- Mantener el respaldo original hasta validar el resultado.

### Mejora recomendada

Como siguiente mejora, el análisis de `INFORMATION_SCHEMA.KEY_COLUMN_USAGE` puede ofrecer incluir automáticamente las tablas relacionadas. También se puede agregar una restauración parcial segura que construya el conjunto mínimo de dependencias y una restauración parcial avanzada para casos excepcionales.

## 12. Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
|---|---|---|
| Restauración parcial sin tablas relacionadas | Datos huérfanos o fallas de claves foráneas | Usar el preflight SQL; respetar bloqueos; aceptar advertencias solo de forma explícita y preferir respaldo total. |
| Eliminación accidental | Pérdida irreversible del respaldo | Permiso separado, modal informativa, confirmación de contraseña, auditoría y política de retención de MinIO. |
| Restauración sobre datos equivocados | Sobrescritura o pérdida de datos actuales | Identificador visible, doble confirmación, respaldo previo, ventana de mantenimiento y destino verificado. |
| Worker detenido | Tareas pendientes indefinidamente | Monitorear Horizon, Redis y estado `pending`; configurar alertas y reinicio supervisado. |
| MinIO no disponible | No se pueden leer o escribir manifiestos | Alta disponibilidad, pruebas de conectividad, permisos mínimos y monitoreo del bucket. |
| Credenciales expuestas | Acceso a bases o respaldos | Secretos fuera de Git, rotación, TLS, políticas de bucket y mínimo privilegio. |
| Falta de espacio | Dumps incompletos o fallas de subida | Cuotas, alertas, retención, limpieza controlada y validación de tamaño. |
| Comandos ausentes o incompatibles | Jobs fallidos | Instalar y versionar `mysqldump`, `mysql`, `mongodump` y `mongorestore` en los workers. |
| Importación concurrente | Corrupción lógica o resultados imprevisibles | Lock distribuido, ventanas de mantenimiento y coordinación con escrituras de la aplicación. |
| Relojes desincronizados | Fechas operativas confusas | NTP, zona horaria consistente y uso de timestamps ISO 8601 en manifiestos. |
| Manifiesto corrupto | Respaldo no visible en la interfaz | Validar JSON, conservar copias/versionado de objetos y monitorear errores de lectura. |

## 13. Procedimiento operativo recomendado

### Antes de crear un respaldo

1. Confirmar que MinIO responde desde el nodo web y desde el nodo worker.
2. Confirmar que Redis está disponible.
3. Confirmar que Horizon está procesando la cola `default`.
4. Confirmar que los binarios de base de datos existen en el worker.
5. Comprobar espacio disponible y política de retención.
6. Para respaldo parcial, revisar relaciones y dependencias.

### Para crear el respaldo

1. Entrar a `Database Backup`.
2. Elegir respaldo total o selección parcial.
3. Verificar la selección.
4. Enviar la solicitud.
5. Esperar `Pendiente / en cola`, después `Creando` y finalmente `Completado`.
6. Verificar registros, peso, componentes e identificador.

### Para validar un respaldo

1. Revisar que exista `manifest.json` y todos los componentes esperados.
2. Comprobar que el estado sea `succeeded`.
3. Comparar registros y peso con el origen.
4. Realizar restauraciones de prueba periódicas en un ambiente aislado.
5. Documentar el resultado de la prueba y la fecha.

### Para restaurar

1. Seleccionar un respaldo completado.
2. Confirmar su identificador y fecha.
3. Crear un respaldo de la base destino si los datos actuales deben conservarse.
4. Confirmar la restauración.
5. Vigilar Horizon y la vista hasta `Restaurado`.
6. Validar integridad, conteos, aplicación y referencias.

### Para eliminar

1. Confirmar que el respaldo ya no esté sujeto a retención o auditoría.
2. Verificar el identificador en la modal.
3. Confirmar la contraseña y la eliminación.
4. Comprobar que el manifiesto y componentes ya no aparezcan.

## 14. Despliegue y mantenimiento

Después de actualizar el código:

```bash
git pull origin database-backup
php artisan db:seed --class=DatabaseBackupPermissionsSeeder
php artisan optimize:clear
```

En los workers se debe reiniciar Horizon de acuerdo con el procedimiento de despliegue de la aplicación para que cargue el código nuevo. No se ejecutaron PHPUnit ni lint PHP en el entorno de desarrollo usado para esta implementación porque no estaban disponibles PHP/Composer/vendor; debe ejecutarse la batería completa en CI o en un entorno con dependencias instaladas.

## 15. Limitaciones conocidas

- No se guarda un catálogo histórico en una tabla SQL; el listado depende de los manifiestos existentes en MinIO.
- El análisis automático cubre claves foráneas SQL en la Etapa 1; todavía no cubre referencias lógicas entre colecciones MongoDB.
- La restauración opera sobre las conexiones configuradas en el worker que procesa el job.
- La recuperación ante desastre requiere que MinIO, Redis, bases de datos y configuración estén respaldados y disponibles por separado.
- El conteo de registros es informativo y puede cambiar mientras se crea un respaldo.

## 16. Validación previa de integridad referencial — Etapa 1

La solución incluye un preflight de restauración parcial implementado en `app/Services/DatabaseBackupIntegrityService.php`.

El servicio:

1. Lee el manifiesto desde MinIO.
2. Identifica las tablas SQL reales incluidas en el componente del respaldo.
3. Consulta `information_schema.KEY_COLUMN_USAGE`.
4. Construye las dependencias padre-hija mediante claves foráneas.
5. Comprueba si la tabla padre está incluida en el respaldo.
6. Comprueba si la tabla padre existe en la base destino.
7. Clasifica cada dependencia como `info`, `warning` o `critical`.
8. Guarda el resultado en `manifest.json` bajo `integrity_check`.

Los estados del preflight son:

- `passed`: no se detectaron dependencias SQL omitidas.
- `warning`: la tabla padre existe en destino, pero no está incluida en el respaldo; se requiere aceptación explícita.
- `blocked`: la tabla padre no está incluida y tampoco existe en destino; la restauración se rechaza.

La ruta protegida es:

```text
POST /database-backup/{backup}/preflight
admin.backups.preflight
```

El job `RestoreDatabaseBackup` repite la validación justo antes de ejecutar `mysql` o `mongorestore`. Por lo tanto, la seguridad no depende del navegador ni de que el usuario haya llamado previamente al endpoint. Una advertencia solo puede continuar si el administrador envía `integrity_acknowledged=1`; un bloqueo no puede omitirse desde la interfaz.

La validación está limitada a claves foráneas SQL. Las referencias lógicas entre colecciones MongoDB todavía no se analizan porque no están declaradas formalmente en el motor. El reporte deja esta limitación explícita en `scope` y `notes`.

No se requiere una migración: el reporte se persiste dentro del manifiesto privado de MinIO.

## 17. Validación profunda — Etapa 2

La Etapa 2 amplía el preflight con dos mecanismos:

1. **Importación SQL temporal opcional.** Cuando `DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE=true`, el servicio descarga `database.sql` desde MinIO, crea una base temporal con prefijo `DATABASE_BACKUP_PREFLIGHT_TEMP_PREFIX`, importa el dump y elimina la base temporal al terminar. Si la importación falla, la restauración queda bloqueada.
2. **Referencias lógicas MongoDB configurables.** Las relaciones que MongoDB no declara como claves foráneas se pueden registrar en `config/database_backups.php`:

```php
'mongodb_relations' => [
    [
        'from_collection' => 'orders',
        'from_field' => 'customer_id',
        'to_collection' => 'customers',
        'to_field' => '_id',
    ],
],
```

Si se selecciona `orders` sin `customers`, el preflight produce advertencia cuando la colección padre existe en destino y bloqueo cuando no existe. Las referencias lógicas no declaradas en esta configuración no pueden descubrirse automáticamente.

La importación temporal requiere que el usuario de MySQL/MariaDB tenga permisos `CREATE DATABASE` y `DROP DATABASE`, además de suficiente espacio temporal. Debe activarse gradualmente y probarse en un entorno controlado. Si se deja desactivada, la Etapa 1 de claves foráneas SQL continúa funcionando.

### 17.1 Activación operativa

La opción se activa en el archivo `.env` real de cada nodo que ejecute la aplicación o workers de Horizon. No es suficiente modificar `.env.example`:

```env
DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE=true
DATABASE_BACKUP_PREFLIGHT_TEMP_PREFIX=backup_preflight_
```

El prefijo se normaliza para que solo contenga letras, números y guion bajo. El nombre final de la base temporal se deriva del UUID del respaldo y se limita a 60 caracteres.

Antes de habilitarla en producción:

1. Confirmar que el usuario de `DB_USERNAME` puede crear y eliminar bases temporales.
2. Confirmar que existe espacio suficiente para descargar e importar el dump.
3. Confirmar que el binario configurado en `BACKUP_MYSQL_BINARY` está disponible en el worker.
4. Probar primero con un respaldo pequeño en un ambiente controlado.
5. Confirmar que la política de seguridad permite `CREATE DATABASE` y `DROP DATABASE` para esa cuenta.

Después de cambiar `.env`, limpiar la configuración y reiniciar los procesos persistentes:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan horizon:terminate
```

El supervisor de procesos debe levantar Horizon nuevamente. En una instalación distribuida, la variable debe ser consistente en los nodos web y en todos los workers que puedan procesar `RestoreDatabaseBackup`.

### 17.2 Flujo de ejecución y limpieza

Al pulsar **Validar integridad**, el servicio descarga el componente SQL desde MinIO a `storage/app/backup-temp/preflight-<uuid>`, crea una base temporal, importa el dump y elimina la base y el directorio temporal dentro de `finally`. Si la creación de la base falla, no se ejecuta un `DROP` destructivo sobre una base que no haya sido creada por el preflight.

Un resultado `passed` confirma que la importación temporal finalizó correctamente; no sustituye las pruebas funcionales posteriores ni valida referencias lógicas MongoDB que no estén declaradas en la configuración. Un resultado `failed` agrega un hallazgo crítico y bloquea la restauración.

### 17.3 Comprobación posterior

Después de una prueba, revisar:

```bash
mysql -e "SHOW DATABASES LIKE 'backup_preflight_%';"
```

La consulta debe no devolver bases temporales cuando el proceso terminó correctamente. También debe verificarse que el manifiesto en MinIO conserve `integrity_check.deep_check` y el estado del preflight. Si una base temporal permanece, conservar el identificador del respaldo, revisar logs del worker y eliminarla solo después de confirmar que pertenece al proceso fallido.

Para desactivar la validación profunda, cambiar el valor a `false`, ejecutar `php artisan optimize:clear` y reiniciar Horizon. La validación de claves foráneas SQL de la Etapa 1 seguirá activa.

## 18. Material de presentación

La carpeta `docs` incluye una presentación de apoyo para explicar el flujo completo a otros equipos:

```text
docs/database-backup-presentacion.pptx
```

Recorre nueve temas: panorama del flujo, arquitectura distribuida, organización en MinIO, activación de la validación profunda, ejecución del preflight, restauraciones parciales con sus severidades, procedimiento operativo y checklist de producción. Debe actualizarse cuando cambien las variables de entorno o el comportamiento del preflight.
