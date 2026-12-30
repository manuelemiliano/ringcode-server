## 1. Requerimientos del Aplicativo Móvil (Android)

### Requisitos Funcionales (RF)

- **RF-01 Autenticación por correo:** Registro e inicio de sesión mediante correo electrónico (validado vía código de verificación enviado por email) y contraseña. Flujo de recuperación de contraseña por correo.
    
- **RF-02 Gestión de múltiples activos:** Alta ilimitada de timbres digitales por cuenta (casa, departamento, oficina, vehículo, objetos, volantes).
    
- **RF-03 Tipos de timbre:**
    
    - **Individual:** Vinculado a un propietario y sus miembros.
        
    - **Condominio:** QR maestro con directorio de números interiores (solo etiquetas de unidad, sin datos personales). Cada interior se vincula a una cuenta individual mediante correo electrónico.
        
- **RF-04 Personalización y exportación de QR:** Edición visual del QR, guardado local, descarga imprimible y función de compartir.
    
- **RF-05 Geovalla (Geofencing):** Activación/desactivación por QR con coordenadas y radio de tolerancia (recomendado: mínimo 50–100 m) para exigir presencia física al visitante.
    
- **RF-06 Miembros e invitaciones:** Vinculación ilimitada de miembros por dos vías:
    
    - Correo electrónico (requiere que el invitado ya tenga cuenta registrada).
        
    - Código temporal de 8 dígitos (un solo uso, con expiración).
        
- **RF-07 Recepción de invitaciones:** Bandeja dentro de la app para aceptar o rechazar accesos a timbres invitados.
    
- **RF-08 Previsualización antes de contestar:** Visualización de la fotografía capturada del visitante en la pantalla de llamada entrante antes de aceptar la videollamada.
    
- **RF-09 Videollamada bidireccional y atención exclusiva (1 a 1):**
    
    - Timbrado simultáneo en todos los dispositivos vinculados.
        
    - El primer miembro en contestar toma la llamada en exclusiva (audio y video bidireccional, sin límite de duración ni cantidad de llamadas).
        
    - El resto de dispositivos detienen el timbre de inmediato y quedan fuera de la llamada.
        
- **RF-10 Tonos y alertas:** Notificaciones push de alta prioridad integradas con `TelecomManager` (`ConnectionService`) y selección de tonos locales del dispositivo.
    
- **RF-11 Bitácora y grabación local:**
    
    - Almacenamiento local (SQLite/Room) del historial de llamadas y descarga local de la fotografía del visitante.
        
    - Grabación de audio y video de la llamada directamente en el almacenamiento interno de Android (captura directa de _streams_ desde el SDK WebRTC).
        
- **RF-12 Modo Pausa:** Deshabilitación temporal del timbre (2h, 8h, 1 semana, indefinido o personalizado) con mensaje de texto visible para el visitante al escanear el QR.