# Manual de usuario — Database Backup

## 1. ¿Para qué sirve esta sección?

**Database Backup** permite guardar una copia de información importante del sistema y utilizarla más adelante si se necesita recuperar datos.

Desde esta pantalla puedes:

- Crear una copia completa.
- Crear una copia de elementos específicos.
- Consultar el avance de una copia.
- Ver cuánto ocupa y cuántos registros contiene.
- Restaurar una copia anterior.
- Eliminar una copia que ya no necesites.

Las copias se guardan en un almacenamiento central. Esto permite que puedan ser consultadas desde los diferentes servidores del sistema.

## 2. Antes de comenzar

Ten en cuenta lo siguiente:

- Crear una copia puede tardar varios minutos.
- Mientras la copia se prepara, no cierres la solicitud ni la envíes varias veces.
- Restaurar una copia puede reemplazar información que actualmente está en el sistema.
- Eliminar una copia es permanente y no se puede deshacer.
- Si no ves la opción `Database Backup`, significa que tu usuario no tiene permiso para utilizarla.

## 3. Entrar a Database Backup

1. Inicia sesión normalmente.
2. Abre el menú lateral.
3. Entra a **Administración**.
4. Selecciona **Database Backup**.

Si la opción no aparece, solicita al administrador que te asigne el permiso correspondiente.

## 4. Crear una copia completa

Una copia completa incluye todas las fuentes disponibles para el sistema.

1. En la pantalla de **Database Backup**, localiza la tarjeta **Nuevo respaldo**.
2. Activa la opción **Respaldo total de la base de datos**.
3. Presiona **Encolar respaldo**.
4. La copia aparecerá en la tabla inferior con el estado **Pendiente / en cola**.

La copia no necesariamente comienza de inmediato. El sistema la coloca en una lista de tareas y la procesa cuando hay un trabajador disponible.

## 5. Crear una copia seleccionada

Puedes elegir solamente algunas tablas o colecciones si no necesitas guardar todo.

1. En **Nuevo respaldo**, no actives **Respaldo total**.
2. En la sección **Tablas SQL**, marca las tablas que deseas incluir.
3. En la sección **Colecciones MongoDB**, marca las colecciones que deseas incluir.
4. También puedes utilizar **Seleccionar todas** en cualquiera de las dos secciones.
5. Presiona **Encolar respaldo**.

### Importante sobre las copias seleccionadas

Una copia seleccionada puede depender de otra información. Por ejemplo, los pedidos pueden necesitar clientes, productos o detalles relacionados. Si guardas solamente una parte, la copia puede no tener todo lo necesario para reconstruir la información correctamente.

Para una recuperación importante o de producción, se recomienda usar **Respaldo total**. Si necesitas una copia seleccionada, consulta primero con la persona responsable de la base de datos.

## 6. Entender la tabla de respaldos

Cada fila representa una copia o una tarea.

### Identificador

Es una referencia corta, por ejemplo:

```text
DB-A1B2C3D4
```

Utiliza este identificador cuando necesites confirmar que estás trabajando con la copia correcta. La fecha, la cantidad de registros y el peso también ayudan a identificarla.

### Estados

- **Pendiente / en cola:** la solicitud fue recibida y espera ser procesada.
- **Creando:** la copia se está preparando.
- **Completado:** la copia terminó correctamente y puede restaurarse.
- **Restaurando:** se está utilizando la copia para recuperar información.
- **Restaurado:** la última restauración terminó correctamente.
- **Fallido:** ocurrió un problema durante la creación o restauración.

### Datos que aparecen en la tabla

- **Fecha:** momento en que se solicitó la copia.
- **Última restauración:** fecha y hora de la última restauración correcta de esa copia.
- **Registros:** cantidad aproximada de registros incluidos.
- **Peso:** espacio que ocupan los archivos.
- **Componentes:** cantidad de archivos que forman la copia.

## 7. Esperar a que termine una copia

Después de enviarla, observa la tabla hasta que el estado cambie a **Completado**.

Mientras exista una tarea pendiente o en proceso:

- Mantén disponible la conexión con el sistema.
- Avisa al equipo técnico si permanece mucho tiempo en **Pendiente / en cola**.
- No vuelvas a crear la misma copia varias veces sin confirmar primero el estado anterior.

Si aparece **Fallido**, revisa el mensaje mostrado debajo de la fila y comunícalo al equipo técnico. No elimines la copia fallida hasta que se haya revisado el motivo, salvo que exista una instrucción para hacerlo.

## 8. Restaurar una copia

Restaurar significa utilizar una copia guardada para reemplazar o recuperar información en el sistema. Es una acción delicada.

### Antes de restaurar

1. Confirma el **Identificador** de la copia.
2. Revisa la fecha de creación.
3. Revisa la cantidad de registros y el peso.
4. Comprueba que el estado sea **Completado** o **Restaurado**.
5. Si los datos actuales son importantes, solicita primero una copia de seguridad de la situación actual.
6. Informa al equipo responsable si la restauración puede afectar a otros usuarios.

### Pasos para restaurar

1. Busca la copia que deseas utilizar.
2. Presiona **Restaurar**.
3. Se abrirá una ventana de confirmación.
4. Revisa nuevamente el identificador, estado, fecha, registros, peso y componentes.
5. Presiona **Validar integridad**.
6. Revisa las dependencias encontradas.
7. Si aparece una advertencia, marca que entiendes el riesgo para habilitar la restauración.
8. Si la validación bloquea la operación, no será posible restaurar esa copia de forma segura; consulta con el responsable técnico.
9. Presiona **Restaurar respaldo**.
10. Si el sistema lo solicita, confirma tu contraseña.
11. La fila cambiará a **Restaurando**.
12. Cuando termine, aparecerá **Restaurado** y se actualizará **Última restauración**.

La validación revisa las relaciones entre tablas SQL. Si el equipo técnico configuró relaciones entre colecciones MongoDB, también se revisan esas relaciones. Cuando el equipo técnico habilita la validación profunda, puede tardar más porque realiza una comprobación adicional del contenido del respaldo en un espacio temporal.

No cierres la ventana esperando una respuesta inmediata: la restauración se procesa como una tarea. Puedes volver a consultar la pantalla para revisar el avance.

### Después de restaurar

Comprueba con el responsable del sistema que:

- Los datos principales estén disponibles.
- Los registros esperados existan.
- Las relaciones entre información estén completas.
- Las pantallas principales funcionen correctamente.
- No existan datos faltantes o duplicados.

## 9. Eliminar una copia

Eliminar una copia borra la copia completa, no solamente la fila de la pantalla. También se eliminan sus archivos asociados.

1. Busca la copia por su identificador.
2. Presiona **Eliminar**.
3. Revisa la ventana de confirmación.
4. Confirma que el estado, fecha, registros, peso y componentes correspondan a la copia correcta.
5. Presiona **Eliminar respaldo**.
6. Si el sistema lo solicita, confirma tu contraseña.

La eliminación puede realizarse incluso si la copia está pendiente o fallida. Esto permite limpiar tareas u objetos que ya no deben conservarse, pero debes verificar antes que no sean necesarios para una recuperación.

## 10. ¿Qué significa “Última restauración”?

La columna **Última restauración** indica cuándo terminó correctamente la última recuperación de esa copia.

- **Nunca:** la copia todavía no se ha utilizado para restaurar.
- Una fecha y hora: la copia sí fue restaurada correctamente.

En la parte superior de la pantalla también aparece la referencia de la última copia restaurada, por ejemplo:

```text
Última restauración: DB-A1B2C3D4 · 06/12/2026 09:00:00
```

Esto ayuda a confirmar rápidamente cuál fue la última copia utilizada.

## 11. Qué hacer ante problemas

### La copia permanece en “Pendiente / en cola”

Es posible que el sistema esté esperando a que un trabajador quede disponible. Si el estado no cambia después de un tiempo razonable, informa al equipo técnico indicando el identificador de la tarea.

### La copia aparece como “Fallido”

No intentes restaurarla. Anota el identificador y el mensaje mostrado. El equipo técnico debe revisar el motivo antes de repetir la operación.

### La restauración aparece como “Fallido”

No realices varias restauraciones consecutivas. Comunica el identificador, la hora aproximada y el mensaje de error. Es posible que se necesite revisar las relaciones entre los datos o el estado de la base destino.

### No aparece la opción de restaurar o eliminar

Tu usuario puede tener permiso para consultar, pero no para realizar acciones. Solicita al administrador el permiso correspondiente.

### La pantalla solicita la contraseña nuevamente

Es una medida de seguridad para confirmar que realmente autorizas una operación que puede modificar o eliminar información. Es normal en restauraciones y eliminaciones.

## 12. Recomendaciones de uso

- Usa copias completas antes de cambios importantes.
- Crea una copia antes de solicitar una restauración.
- No elimines la única copia disponible.
- Conserva varias copias de fechas diferentes según la política de tu organización.
- Utiliza siempre el identificador para confirmar que seleccionaste la copia correcta.
- Para recuperaciones críticas, prueba primero la copia en un ambiente controlado.
- Si seleccionas elementos específicos, consulta las relaciones entre ellos antes de restaurar.
- Reporta cualquier estado fallido y no ocultes el mensaje de error.

## 13. Resumen rápido

### Para crear

1. Entrar a **Administración → Database Backup**.
2. Elegir **Respaldo total** o seleccionar elementos.
3. Presionar **Encolar respaldo**.
4. Esperar el estado **Completado**.

### Para restaurar

1. Buscar una copia **Completada**.
2. Presionar **Restaurar**.
3. Revisar sus datos en la modal.
4. Confirmar la restauración y la contraseña si se solicita.
5. Esperar el estado **Restaurado**.

### Para eliminar

1. Buscar una copia por su identificador.
2. Presionar **Eliminar**.
3. Revisar la información.
4. Confirmar solamente si estás seguro.

## 14. Activación de la validación profunda para el equipo técnico

Esta sección es para la persona responsable de la instalación. El usuario final no necesita cambiar estas opciones para crear o restaurar copias.

La validación profunda comprueba que el archivo SQL pueda importarse en una base temporal antes de modificar la base real. Para activarla, el equipo técnico debe cambiar en el archivo `.env` del entorno:

```env
DATABASE_BACKUP_PREFLIGHT_TEMP_DATABASE=true
DATABASE_BACKUP_PREFLIGHT_TEMP_PREFIX=backup_preflight_
```

Después debe limpiar la configuración y reiniciar el trabajador de tareas:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan horizon:terminate
```

La cuenta de la base de datos necesita permiso para crear y eliminar bases temporales. La comprobación puede tardar más y utiliza espacio adicional. Por eso se recomienda probar primero con una copia pequeña y confirmar que no queden bases con el prefijo `backup_preflight_`.

Si la importación temporal falla, la pantalla bloqueará la restauración y mostrará el motivo. El equipo técnico debe revisar el error antes de volver a intentarlo. Para desactivar esta comprobación, debe cambiar `true` por `false`, limpiar la configuración y reiniciar Horizon nuevamente.

Las relaciones entre colecciones MongoDB solo se revisan cuando el equipo técnico las declara en `config/database_backups.php`; no se deben inventar relaciones que no correspondan al modelo real de la aplicación.
