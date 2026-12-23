# Plan Independiente de Actualización del Framework Base (Cliente SSO `AUTH_MODE=remote`)

> **Propósito:** Corregir los hallazgos detectados que pertenecen al **Framework Base Mañutí** (protegido por la Guardia de Inmutabilidad en el repositorio `SingleSignOn`).  
> **Plan hermano (Servidor SSO / Paquete `singlesignon`):** [PLAN_CORRECCION_SSO_COMPLETO.md](file:///var/www/SingleSignOn/docs/PLAN_CORRECCION_SSO_COMPLETO.md)  
> **Rama base de trabajo:** `framework-base` (o repositorio `upstream` del framework Mañutí)  
> **Rama a crear antes de iniciar:** `fix/framework-sso-client-hardening` (creada desde `framework-base` / `upstream/main`)  
> **Calidad obligatoria:** PHPUnit 12 + Larastan Nivel 9 (`phpstan.neon` raíz del framework).

---

## 1. Justificación de Independencia (Regla de la Guardia de Inmutabilidad)

El script `packages/singlesignon/scripts/guardia-inmutabilidad.sh` prohíbe modificar archivos del framework anfitrión (`app/*`, `config/*`, `routes/*`, `resources/*`, `.env.example`) dentro de la rama del paquete `singlesignon`.

Por ello, las correcciones del **lado aplicativo cliente** deben:
1. Desarrollarse en una rama independiente nacida de `framework-base` (o en el repositorio `upstream` del framework Mañutí).
2. Validarse con PHPUnit y **Larastan Nivel 9** del framework (`vendor/bin/phpstan analyse -c phpstan.neon --memory-limit=1G`).
3. Propagarse a todos los aplicativos clientes (`AUTH_MODE=remote`) y posteriormente sincronizarse hacia `SingleSignOn` actualizando la rama `framework-base` y haciendo `git merge framework-base` en `main` — manteniendo intacta la Guardia de Inmutabilidad en todo momento.

---

## 2. Alcance Exacto de Hallazgos del Framework Base

| # | Hallazgo | Archivo(s) en Framework Base | Corrección requerida |
| :-: | :--- | :--- | :--- |
| **F-01** | **Login CSRF en `state`** (guardado en `cache()` global sin vincular a sesión) | `app/Http/Controllers/Sso/SsoClientController.php` | Vincular `state` (y `code_verifier` + `nonce`) a la sesión del usuario (`session()->put(...)` / `session()->pull(...)`), o a `cache()` indexado por `session()->getId() . ':' . $state`. |
| **F-02** | **Session Fixation en callback** (`Auth::login()` sin regenerar sesión) | `app/Http/Controllers/Sso/SsoClientController.php` | Ejecutar `$request->session()->regenerate()` inmediatamente después de `Auth::login($usuarioLocal)` y restaurar los metadatos `sso_*` en la sesión regenerada. |
| **F-03** | **Soporte PKCE (`S256`) y `nonce` OIDC en el cliente** | `app/Http/Controllers/Sso/SsoClientController.php`, `config/sso.php` | Generar `code_verifier` (64 chars) y `code_challenge` (`S256`) + `nonce` en `login()`; enviar `code_challenge`, `code_challenge_method=S256`, `scope`, `nonce` a `/sso/authorize`; enviar `code_verifier` en `POST /sso/token`; validar `nonce` si viene `id_token`. |
| **F-04** | **Desajuste de `state` y URL en `ValidateSsoSession` + clave Redis `blacklist`** | `app/Http/Middleware/ValidateSsoSession.php`, `app/Models/SsoSession.php`, `config/sso.php` | Redirigir tráfico web no autenticado a `route('sso.client.login')` (unificando generación de `state`/PKCE en un solo punto); declarar `'blacklist' => 'sso:blacklist:'` en `config/sso.php`. |
| **F-05** | **Single Logout (SLO) roto en `POST /auth/sso/logout` y bucle en logout local** | `app/Http/Controllers/Sso/SsoClientController.php`, `app/Http/Controllers/AuthController.php`, `routes/sso/client.php`, `config/sso.php`, `resources/views/sso/logged-out.blade.php` | Unificar lógica de logout en un servicio `SsoClientLogoutService` (invocado **solo** cuando `config('sso.mode') === 'remote'`): marcar `SsoSession` inactiva, hacer `Auth::logout()`, invalidar sesión, en `type=global` llamar `/sso/logout` y redirigir el navegador a `config('sso.end_session_path', '/sso/signout')` (manteniendo `/sso/signout?redirect=...` por defecto para retrocompatibilidad con el servidor SSO actual y permitiendo cambiar a `/sso/end-session` con `post_logout_redirect_uri` cuando el IdP tenga OIDC); en `type=local` o expulsión remota (`local_only=true`) mostrar vista neutra `sso.logged-out` con botón "Iniciar sesión nuevamente" (evitando el bucle de auto-login). |
| **F-06** | **Renovación silenciosa de sesión (`refresh_token`) en cliente** | `database/migrations/*_add_refresh_token_to_sso_sessions_table.php`, `app/Models/SsoSession.php`, `app/Http/Controllers/Sso/SsoClientController.php`, `app/Http/Middleware/CheckActiveSession.php` | En migración defensiva (`if (Schema::hasTable('sso_sessions'))` + `Schema::hasColumn`), agregar `refresh_token` e `id_token` cifrados (`encrypted`, `nullable`) en `sso_sessions`; en `CheckActiveSession` (**estrictamente dentro del bloque `config('sso.mode') === 'remote'`**), si el `access_token` expiró pero existe `SsoSession` con `refresh_token` y `config('sso.refresh_enabled', true)`, intentar canje silencioso contra `POST /sso/token` (`grant_type=refresh_token`) antes de forzar cierre de sesión; si falla (revocado/expirado), cerrar sesión limpiamente. |
| **F-07** | **Higiene de `error.blade.php`, `.env.example` y aislamiento en `AUTH_MODE=local`** | `app/Http/Controllers/Sso/SsoClientController.php`, `resources/views/sso/error.blade.php`, `.env.example` | Proteger `SsoClientController::{login,callback,logout}` con `abort_if(config('sso.mode') !== 'remote', 404)` (ya que `routes/web.php` carga `routes/sso/client.php` incondicionalmente); corregir comilla faltante en `lang="..."`, ortografía y agregar botón secundario **"Cerrar sesión global / Cambiar de cuenta"** en `error.blade.php`; limpiar secretos reales en `.env.example`, revisar `AUTH_MODE=local` por defecto para apps nuevas sin SSO y documentar `SSO_PKCE_ENABLED`, `SSO_REFRESH_ENABLED`, `SSO_SCOPES`, `SSO_JWKS_URI`, `SSO_END_SESSION_PATH`. |

---

## 2.1 Blindajes Obligatorios de No Regresión (`AUTH_MODE=local` y Despliegue Escalonado)

Para garantizar **cero regresiones** en aplicaciones derivadas que operan sin SSO (`AUTH_MODE=local`) y compatibilidad total si un cliente actualiza antes que el servidor SSO:

1. **`AuthController::logout()`:** El servicio `SsoClientLogoutService` **solo** se invoca dentro de `if (config('sso.mode') === 'remote')`. El flujo de logout local (`Auth::logout()` + invalidación + `redirect('/login')`) debe permanecer intacto y cubierto por pruebas feature.
2. **Aislamiento de rutas cliente en `AUTH_MODE=local`:** Como `routes/web.php` carga `routes/sso/client.php` incondicionalmente, se mantienen las rutas nombradas (evitando romper `route('sso.client.*')` en vistas/tests), pero `SsoClientController::login()`, `callback()` y `logout()` deben ejecutar `abort_if(config('sso.mode') !== 'remote', 404)`.
3. **`CheckActiveSession`:** La lógica de lectura de `SsoSession` y renovación silenciosa con `refresh_token` queda **estrictamente** dentro de `if (config('sso.mode') === 'remote')`, sin afectar el flujo `LoginModel` de `AUTH_MODE=local`.
4. **Migración defensiva de `sso_sessions`:** Envolver `Schema::table('sso_sessions', ...)` dentro de `if (! Schema::hasTable('sso_sessions')) { return; }` y verificar `! Schema::hasColumn('sso_sessions', ...)` antes de agregar `refresh_token` e `id_token`.
5. **Retrocompatibilidad de `end_session_path`:** `config('sso.end_session_path', '/sso/signout')` usa `/sso/signout` por defecto (ya existente en el servidor SSO actual y retrocompatible tras la Fase 5 OIDC), evitando errores `404` si un aplicativo cliente despliega esta actualización antes de que el servidor SSO habilite `/sso/end-session`.

---

## 3. Fases Progresivas del Plan Independiente (Framework Base)

### Fase F0 — Preparación de Rama del Framework Base
1. Verificar estado limpio y crear rama desde `framework-base` (en el repo del framework base / `upstream`):
   ```bash
   git checkout -b fix/framework-sso-client-hardening framework-base
   ```
2. Ejecutar baseline:
   ```bash
   vendor/bin/phpstan analyse -c phpstan.neon --memory-limit=1G
   php artisan test
   ```
3. **Commit F0:** `chore(sso-client): fase F0 línea base QA para endurecimiento del cliente SSO`

### Fase F1 — Seguridad OAuth 2.1 del Cliente (`state` en sesión, Session Regeneration, PKCE `S256`, `ValidateSsoSession`, `config/sso.php`)
1. Actualizar `config/sso.php` incorporando `pkce_enabled`, `refresh_enabled`, `scopes`, `jwks_uri`, `end_session_path` (default `'/sso/signout'`), `redis_keys.blacklist`.
2. Refactorizar `SsoClientController::login()` y `callback()`:
   * Agregar `abort_if(config('sso.mode') !== 'remote', 404)` al inicio de `login()`, `callback()` y `logout()` para aislar apps en `AUTH_MODE=local`.
   * Almacenar `sso_oauth_state`, `sso_pkce_verifier` y `sso_oidc_nonce` en `session()` (con `pull()` de un solo uso).
   * Enviar `code_challenge`, `code_challenge_method=S256`, `scope` y `nonce` en `authorize`.
   * Enviar `code_verifier` en `POST /sso/token`.
   * Ejecutar `$request->session()->regenerate()` tras `Auth::login($usuarioLocal)` preservando datos `sso_*`.
   * Si el SSO retorna `id_token`, validar `nonce` (y firma contra JWKS/public key si está configurado).
3. Corregir `ValidateSsoSession::noAutenticado()` para redirigir peticiones web a `route('sso.client.login')` en lugar de duplicar la generación de `state` incompatible.
4. Pruebas unitarias/feature (incluyendo verificación de `404` en `AUTH_MODE=local`) + Larastan Nivel 9.
5. **Commit F1:** `fix(sso-client): fase F1 corregir Login CSRF en state, session fixation, PKCE S256 y ValidateSsoSession`

### Fase F2 — Unificación de Single Logout (Global y Local sin Bucle)
1. Crear `App\Services\Sso\SsoClientLogoutService` compartido entre `SsoClientController::logout()` y `AuthController::logout()` (**invocado únicamente cuando `config('sso.mode') === 'remote'`**).
2. Garantizar cierre de `SsoSession` en BD, `Auth::logout()`, invalidación de sesión y regeneración CSRF en ambos endpoints, manteniendo intacto el flujo de logout local en `AuthController` cuando `AUTH_MODE=local`.
3. En logout `global`: notificar `POST /sso/logout` y redirigir el navegador usando `config('sso.end_session_path', '/sso/signout')` (usando `redirect` para `/sso/signout` o `post_logout_redirect_uri` + `id_token_hint` si está configurado `/sso/end-session`).
4. En logout `local` o expulsión remota (`local_only=true`): redirigir a la nueva ruta pública `GET /auth/sso/logged-out` (`sso.client.logged_out`) con vista neutra `resources/views/sso/logged-out.blade.php` y botón manual *"Volver a iniciar sesión"*, eliminando el bucle de auto-relogin.
5. Pruebas feature de logout global, logout local, expulsión remota y **no regresión de logout en `AUTH_MODE=local`** + Larastan Nivel 9.
6. **Commit F2:** `fix(sso-client): fase F2 unificar Single Logout global y eliminar bucle de re-login en logout local`

### Fase F3 — Renovación Silenciosa de Sesión con `refresh_token`
1. Agregar migración aditiva **defensiva** (`if (! Schema::hasTable('sso_sessions')) return;` + verificación `Schema::hasColumn`) para `refresh_token` (`text` nullable, cifrado con `encrypted`) e `id_token` (`text` nullable, cifrado) en `sso_sessions`.
2. Persistir `refresh_token` (e `id_token` para `id_token_hint` en RP-Initiated Logout) en `SsoClientController::callback()` cuando el servidor SSO los incluya en la respuesta.
3. En `CheckActiveSession` (**estrictamente dentro de `if (config('sso.mode') === 'remote')`**): cuando la sesión `SsoSession` alcanzó `token_expires_at` pero tiene `refresh_token` y `config('sso.refresh_enabled', true)`:
   * Ejecutar canje `grant_type=refresh_token` con lock atómico (`Cache::lock("sso_refresh:{$ssoSessionId}", 10)`) para evitar condiciones de carrera con múltiples peticiones AJAX simultáneas (que dispararían falsos positivos de Reuse Detection en el IdP).
   * Actualizar `jti`, `access_token`, `refresh_token` y `token_expires_at` en `sso_sessions` y en `session()`.
   * Si el SSO rechaza el refresh (`400`/`401`), forzar cierre de sesión limpio.
4. Pruebas feature de renovación silenciosa, concurrencia con lock, rechazo tras revocación y **no regresión de `CheckActiveSession` en `AUTH_MODE=local`** + Larastan Nivel 9.
5. **Commit F3:** `feat(sso-client): fase F3 renovación silenciosa con refresh_token y lock anti-carrera`

### Fase F4 — Higiene de Vistas, `.env.example`, Documentación y Sincronización
1. Corregir `resources/views/sso/error.blade.php` (HTML válido, ortografía y botón *"Cambiar de cuenta / Cerrar sesión global"* apuntando a `config('sso.end_session_path', '/sso/signout')`).
2. Limpiar secretos de ejemplo en `.env.example`, revisar `AUTH_MODE=local` por defecto para apps nuevas sin SSO y documentar todas las variables SSO nuevas (`SSO_PKCE_ENABLED`, `SSO_REFRESH_ENABLED`, `SSO_SCOPES`, `SSO_JWKS_URI`, `SSO_END_SESSION_PATH`).
3. Ejecutar suite completa del framework (`php artisan test`) + `vendor/bin/phpstan analyse -c phpstan.neon --memory-limit=1G` (0 errores en Nivel 9).
4. **Commit F4:** `chore(sso-client): fase F4 higiene de vistas SSO, .env.example y verificación Larastan nivel 9`
5. **Integración al ecosistema:**
   * Hacer PR/merge de `fix/framework-sso-client-hardening` → `upstream/main` (`framework-base`).
   * En el repositorio `SingleSignOn`: asegurarse de tener el árbol limpio (commitear antes cualquier plan pendiente en `docs/`), actualizar `framework-base` (`git fetch upstream && git checkout framework-base && git merge --ff-only upstream/main`), luego en `main` ejecutar `git merge framework-base` y confirmar `bash packages/singlesignon/scripts/guardia-inmutabilidad.sh framework-base local` → `OK`.

---

## 4. Prompt de Ejecución Independiente (Para ejecutar en el Repositorio del Framework Base)

> **Nota antes de pegar en `Framedev12`:** Verifica que la ruta del archivo del plan en la primera línea coincida exactamente con el nombre con el que guardaste este documento en `Framedev12` (por ejemplo `docs/15. PLAN_ACTUALIZACION_FRAMEWORK_BASE_SSO.md` si usas prefijo numérico).

```text
Actúa como AGENTE ORQUESTADOR sobre el repositorio del Framework Base Mañutí (rama base `framework-base` / `upstream/main`) para ejecutar el plan independiente `docs/PLAN_ACTUALIZACION_FRAMEWORK_BASE_SSO.md` (ajusta esta ruta si el archivo tiene prefijo numérico en este repositorio).

### REGLAS DE EJECUCIÓN
1. Crea primero la rama `fix/framework-sso-client-hardening` desde `framework-base` (o `upstream/main`).
2. **Garantía estricta de no regresión para `AUTH_MODE=local` y retrocompatibilidad:**
   - No alteres el flujo de login/logout local en `AuthController` cuando `AUTH_MODE=local`; invoca `SsoClientLogoutService` exclusivamente cuando `config('sso.mode') === 'remote'`.
   - Protege `SsoClientController::{login,callback,logout}` con `abort_if(config('sso.mode') !== 'remote', 404)` manteniendo las rutas nombradas intactas.
   - Condiciona el bloque de renovación con `refresh_token` en `CheckActiveSession` estrictamente a `config('sso.mode') === 'remote'` y a la existencia de una `SsoSession` activa con `refresh_token`.
   - Envuelve la migración de `sso_sessions` en `if (! Schema::hasTable('sso_sessions')) { return; }` y verifica `Schema::hasColumn(...)` antes de añadir columnas.
   - Usa `config('sso.end_session_path', '/sso/signout')` por defecto para mantener retrocompatibilidad con servidores SSO antes de desplegar `/sso/end-session`.
   - Agrega pruebas automatizadas que confirmen explícitamente que `AUTH_MODE=local` (login, logout, `CheckActiveSession` y rutas `/auth/sso/*`) no sufre ninguna regresión.
3. Delega en subagentes especializados:
   - `agent-fw-security`: Fase F1 (`SsoClientController`, `ValidateSsoSession`, `config/sso.php`).
   - `agent-fw-slo`: Fase F2 (`SsoClientLogoutService`, `AuthController`, `routes/sso/client.php`, `logged-out.blade.php`).
   - `agent-fw-refresh`: Fase F3 (migración defensiva `sso_sessions`, `SsoSession`, `CheckActiveSession` con `Cache::lock` anti-carrera).
   - `agent-fw-hygiene-qa`: Fase F4 (`error.blade.php`, `.env.example`, pruebas unitarias/feature incluyendo no regresión `AUTH_MODE=local` y Larastan Nivel 9).
4. Antes del commit de CADA fase (F0, F1, F2, F3, F4), ejecuta obligatoriamente:
   - `vendor/bin/phpstan analyse -c phpstan.neon --memory-limit=1G` (0 errores en Nivel 9)
   - `php artisan test` (100% en verde)
5. Realiza un commit atómico al finalizar cada fase con los mensajes Conventional Commits especificados en el plan. No ejecutes `git push` sin autorización explícita.
6. Entrega un reporte final con commits, resultados de PHPUnit y Larastan Nivel 9, evidencia de pruebas en `AUTH_MODE=local`, y los comandos exactos para sincronizar `framework-base` en `SingleSignOn` preservando la Guardia de Inmutabilidad.
```
