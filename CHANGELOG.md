# Changelog

Todas las versiones del sistema web. El número vive en el archivo `VERSION` y sigue
[versionado semántico](https://semver.org/lang/es/):

- **Mayor** (2.0.0): cambios que rompen algo para usuarios o integraciones.
- **Menor** (1.1.0): funciones nuevas.
- **Parche** (1.0.1): correcciones.

Cada paso de `develop` a `main` sube la versión y agrega su sección aquí; al llegar
a `main`, la GitHub Action `release.yml` crea la etiqueta `vX.Y.Z` y el Release con
estas notas. Fuera de producción la versión se muestra como `vX.Y.Z-dev · commit`.

La app móvil tiene su propio versionado en su repositorio (`app-consultoriainmobiliaria`).

## [1.22.0] - 2026-12-07

### Agregado
- Anuncios: las fotos de los anuncios colocados hace más de 3 meses se borran solas cada noche para no llenar el servidor. El anuncio se queda como histórico (ubicación, tipo, asesor y fechas), se marca como retirado y en el panel muestra «Fotos depuradas el dd/mm/aaaa». Las fotos de ubicaciones de prospectos no se tocan.
- Panel → Anuncios → «Vida de las fotos» (solo super_admin): cambia los meses que se guardan las fotos (0 = no borrar nunca) y muestra cuántos anuncios ya pasaron ese tiempo.

## [1.21.0] - 2026-12-07

### Agregado
- Configuración CRM → Simulador FOVISSSTE: los parámetros del simulador se editan desde el panel (descuento al trabajador, aportación de la dependencia, descuento a pensionados, plazos, topes y rangos de tasa por esquema y programa). La app y el panel calculan con esos valores al momento; la UMA se sigue editando en Configuración CRM → UMA.
- Simulador: programa FOVISSSTE Mujeres, con tasa sugerida del 3.5 %.
- Simulaciones guardadas sin internet desde la app: se reciben por la sincronización, sueltas, ligadas a un prospecto, junto con un prospecto creado sin señal, o después en un prospecto que también se creó sin señal (se liga solo cuando ese prospecto se sube). Requiere app 2.13.1.
- Simulador: crédito conyugal INFONAVIT + FOVISSSTE. FOVISSSTE presta el 100 %; al crédito INFONAVIT del cónyuge (de su precalificación) se le resta la parte que va a escrituras, con porcentaje editable en el panel (5 % mientras la SOFOM lo confirma).
- Simulador: revisión de liquidez por plaza. El neto del talón debe alcanzar para el descuento quincenal; si no, avisa que revise sus préstamos o descuentos vigentes. El lector de talones también saca el importe neto.

### Cambiado
- Simulador, con las reglas que confirmó la SOFOM: el descuento al trabajador es el 30 % del sueldo base en cada plaza activa, en dos descuentos quincenales (el 5 % que aporta la dependencia se suma para calcular el monto). Pensionados: 20 % de la pensión y crédito a 20 años. Para trabajadores activos ya no hay límite de edad (antes el panel los rechazaba después de los 70 y recortaba el plazo).
- Si el archivo trae varios talones, se usa el último talón de pago (por el periodo de pago).
- PDF con varios documentos: el análisis es más rápido con páginas escaneadas (se convierten todas en una sola pasada y se leen con Google Vision en paralelo); el PDF real de 16 páginas tarda unos 5 segundos.
- PDF con varios documentos: las miniaturas duran 2 horas (antes 30 min) y se aceptan todas las secciones del checklist (por ejemplo «trámite»).
- El resultado explica que el monto es estimado (el oficial lo da FOVISSSTE al inscribir), que normalmente se paga en 15 a 18 años porque el crédito está en UMAs, que la subcuenta de vivienda se suma al crédito y que escrituras, avalúo y la comisión de la SOFOM los paga el cliente aparte.

### Corregido
- Al sincronizar desde la app sin señal, un prospecto con una simulación inválida ya no se crea varias veces; y si un lote se reenvía tras perder la respuesta, lo que ya se guardó no se duplica.
- El servidor recorta el plazo igual que la app en lugar de rechazar la simulación; un talón con solo el neto, sin seguros, ya no da un crédito de $0.
- PDF con varios documentos: confirmar dos veces seguidas (doble toque o reintento por mala señal) ya no duplica documentos; si falla a medias no quedan archivos sueltos; y los PDF analizados que no se confirman se borran solos al día siguiente.
- Parámetros del simulador: la tasa sugerida debe estar entre la mínima y la máxima, y los topes deben ser mayores que cero.

## [1.20.0] - 2026-12-07

### Agregado
- App: el asesor puede subir un solo PDF con todos los documentos del cliente. El sistema reconoce cada página por lo que dice, sin importar el orden (acta, INE, CURP, constancia del SAT, talones, comprobante de domicilio, estado de cuenta AFORE/PENSIONISSSTE, carta mandataria, formato universal de aclaración y carta de buró, entre otros). Junta las páginas del mismo documento y propone cómo separarlo. El asesor revisa cada página en miniatura, corrige si hace falta y, al confirmar, cada documento queda en su lugar del checklist para validarlo por separado. Requiere app 2.13.0.
- Si una página trae los datos de otra persona (por ejemplo el acta del cónyuge), se separa y se marca para que el asesor la revise.
- Las páginas escaneadas o en foto también se leen con Google Vision (variable `GOOGLE_VISION_CREDENTIALS`). Sin ella, el asesor elige el tipo de esas páginas.
- Nuevo documento requerido en todos los trámites FOVISSSTE e INFONAVIT: «Carta de autorización para consultar la información crediticia».
- Simulador de crédito Mi FOVISSSTE para la app, con el mismo método que la SOFOM: el sueldo base de cotización sale de los 5 seguros del ISSSTE del talón (suma ÷ 0.10625), se suman las plazas y el pago máximo es el 35 % (30 % por nómina + 5 % de la subcuenta de vivienda). El monto se calcula con la tasa y el plazo elegidos, hasta el tope oficial de 520 UMA (o $1,405,090 en pesos) más la subcuenta. Pensionados: 20 % de la pensión. El talón se lee solo, en PDF o foto, y avisa si algún importe no cuadra. Requiere app 2.13.0.
- Las simulaciones se guardan y se ligan a un prospecto. En la app, el prospecto muestra la última; en el panel, la ficha del prospecto tiene la sección «Simulaciones de crédito» con todas (fecha, asesor, sueldo base, pago máximo, crédito estimado, vivienda, tasa y plazo) y «Ver detalle» con los seguros del ISSSTE capturados.

### Cambiado
- Simulador del panel (Crédito Tradicional y Pensionados): usa el mismo cálculo que la app. Ahora parte del sueldo base de cotización con el 35 % (antes, del sueldo neto con el 30 %, lo que daba montos menores que los de la SOFOM), con tope de 520 UMA, y para pensionados el 20 % de la pensión.

### Corregido
- La lectura automática de PDFs escaneados para prellenar el expediente no funcionaba en producción: faltaba Ghostscript en el servidor y la credencial de Google solo se aceptaba como archivo. Ahora también se acepta pegada o en base64.

## [1.19.0] - 2026-12-07

### Agregado
- Formulario del QR: mientras la app no esté publicada en Google Play, quien tiene Android deja en la página de «¡Listo!» el correo de su cuenta de Google Play para recibir el enlace de descarga. A los super admin les llega un aviso en la campana.
- CRM → Acceso Android: lista de esas personas, con su prospecto y el asesor del QR, y un botón «Enviar enlace» (uno por uno o varios a la vez) que les manda por correo el enlace de la prueba de Google Play con instrucciones para instalar. Muestra un contador de pendientes en el menú.
- Ajustes → App móvil: campo «Enlace de prueba de Google Play» para el enlace que se envía.

### Cambiado
- La página de «¡Listo!» del QR muestra solo la tienda del celular: App Store en iPhone, Google Play en Android y las dos en computadora. En cuanto se ponga la URL real de Google Play en Ajustes → App móvil, en Android aparece el botón de descarga normal en lugar del formulario del correo.

## [1.18.1] - 2026-11-18

### Corregido
- El número de versión al pie del menú lateral del panel ya se ve completo; antes quedaba cortado cuando el menú era largo.

## [1.18.0] - 2026-11-18

### Agregado
- CRM → Gestores: todos los encargos a gestores en una sola lista, solo para el super admin. Muestra el expediente, el gestor, qué tramita, la fecha de entrega (en rojo si ya venció), el estado, los documentos compartidos y subidos, y el último movimiento. Tiene filtros por gestor, estado, solo abiertos y vencidos, y un contador en el menú de los encargos vencidos. Cada fila abre su revisión e historial o el expediente.
- App: el super admin ve desde la app lo que hacen todos los gestores, solo lectura (requiere app 2.12.0).
- App: login único. Una sola pantalla de correo y contraseña para asesores, gestores, super admin y acreditados; el sistema reconoce el tipo de cuenta. Los logins anteriores siguen funcionando para las versiones de la app que ya están instaladas.

### Cambiado
- Los avisos de un gestor en la bandeja de la app abren directo el encargo correspondiente.

## [1.17.0] - 2026-11-18

### Agregado
- Préstamo de vehículos para asesores (motos hoy, coches en el futuro). En el panel, grupo «Vehículos»:
  - **Tipos de vehículo**: fotos obligatorias y checklist de cada tipo (Moto y Coche ya vienen configurados).
  - **Vehículos**: alta con placa, km, gasolina, vencimientos de seguro y tarjeta, y dónde están las llaves.
  - **Reservas**: el super admin autoriza o rechaza. Se atiende al primero que pide, pero el admin puede dar prioridad a otra visita. Al asesor desplazado se le avisa con el motivo y se le ofrece otro vehículo libre.
  - En el detalle de cada reserva se ven las fotos de salida y entrega lado a lado (tablero, vehículo, gasolina), los km recorridos según el tablero y el GPS, y el mapa del recorrido.
  - **Gasolina**: cargas con foto del ticket, pagadas con tarjeta o efectivo de la empresa o por reembolso al asesor, con filtro de reembolsos pendientes y botón «Marcar pagado».
- Desde la app, el asesor pide el vehículo por horas o por todo el día y puede llevárselo a casa a resguardo. Registra la salida y la entrega con fotos y km, y confirma la entrega de llaves en la oficina o con un código de 4 dígitos.
- Licencia de manejo en el perfil. Si no está vigente, el asesor puede pedir el vehículo de todos modos y el admin ve el aviso.
- Avisos automáticos cada 5 minutos: recordatorio de salida y de regreso, «no se presentó» (libera el vehículo para el siguiente) y retraso en la entrega. Al admin le llegan alertas cuando los km no cuadran, el GPS no coincide con el tablero o el vehículo se entrega en reserva de gasolina.

## [1.16.3] - 2026-11-09

### Corregido
- Cobertura → «Citas en esta oficina»: las casillas de los días salían sin nombre y, en oficinas ya existentes, el horario aparecía vacío. Ahora se muestran los días con su nombre y el horario por defecto (lunes a viernes, 9 a 17, 60 y 120 minutos).

## [1.16.2] - 2026-11-09

### Corregido
- «Rendimiento de QR» daba error 500 cuando aún no existía ningún código QR.

## [1.16.1] - 2026-11-09

### Agregado
- CRM → Citas: calendario mensual arriba de la lista, con las citas por día coloreadas por estado y acceso directo a cada una. El asesor ve solo las suyas.

### Cambiado
- Expediente en el panel: los botones del super admin aparecen según el paso del seguimiento. «Enviar a gestor» se deshabilita hasta validar todos los documentos; «Enviado a unidad de valuación» sale en «Trámites gestionados» (o en «Trámites en gestión» si no hay gestor); «Registrar CUV» en «En unidad de valuación»; «Marcar firma» en «Recurso en gestión». Junto al folio se muestra el paso actual.

## [1.16.0] - 2026-11-09

### Agregado
- Citas de asesoría: el asesor (desde el prospecto o expediente) o el acreditado agendan en una oficina o a domicilio eligiendo un hueco libre; la cita nace «solicitada» y el super admin la confirma, reagenda o cancela desde el panel (CRM → Citas) o la app. Acreditado y asesor reciben aviso en cada cambio; recordatorios automáticos un día antes y dos horas antes.
- Una sola agenda (la del super admin): un hueco ocupado en una oficina lo está en todas. Oficinas y horarios se configuran en Configuración del sitio → Cobertura (recibe citas, días, horario, duración en oficina y a domicilio).
- API: `/citas/oficinas`, `/citas/disponibilidad`, `/citas` y acciones; y lo mismo bajo `/acreditado/citas`.

## [1.15.0] - 2026-11-09

### Agregado
- Seguimiento del trámite en 7 pasos fijos, iguales para todos, que avanzan solos: Validación de documentos → Trámites en gestión (todos los documentos validados) → Trámites gestionados (todos los encargos a gestores terminados) → En unidad de valuación (botón del super admin) → Recurso en gestión (al registrar la CUV) → Firma (botón) → Crédito entregado (al cerrar). Si se rechaza un documento ya validado, regresa a Validación.
- Cada paso tiene un mensaje para el acreditado editable en Panel → App móvil; al avanzar, el acreditado recibe push y el asesor su aviso. Antes el aviso por cambio de etapa no se enviaba nunca.
- CUV (Clave Única de Vivienda, 16 dígitos): la registra el super admin (panel o app) o el gestor con encargo, a mano y con foto o PDF opcional. Avisa al acreditado, al asesor y a los super admin.
- Avisos nuevos al acreditado: documento aprobado, expediente enviado al gestor, gestor terminó.
- Bandeja de notificaciones en la app para asesor, gestor, super admin y acreditado (`/notificaciones`): historial, leídas y no leídas, texto completo. Solo lectura, no se borran. Los avisos del acreditado ahora también se guardan.

### Cambiado
- Documentos validados: el asesor ya no los reemplaza ni los borra, solo los ve. Los documentos subidos por gestores y la CUV también son de solo lectura para el asesor.

## [1.14.0] - 2026-11-09

### Cambiado
- La liga del QR impreso ya no manda a la tienda: cuenta el escaneo y abre un formulario corto en el navegador (`/qr/{codigo}`) con el asesor ya puesto. Funciona igual en iPhone, Android y computadora, y captura al prospecto en el momento del escaneo aunque nunca instale la app. Atribución exacta sin adivinar.
- Etiqueta «Solicitudes» pasa a «Prospectos» en Códigos QR y Rendimiento de QR (incluye los del formulario y los de la app).

### Agregado
- Formulario del QR: nombre, teléfono, crédito de interés, municipio y correo opcionales, aviso de privacidad, honeypot y límite de envíos. Crea el prospecto asignado al asesor con origen «QR impreso» (o lo reutiliza si el teléfono ya existía; con otro asesor marca conflicto).
- Página de gracias con WhatsApp y llamada al asesor, botones de descarga (Play con `referrer`) y opción de crear la contraseña para entrar a la app ya ligado al asesor y a su prospecto.
- Al registrarse en la app sin código, si ya existe un prospecto con el mismo teléfono o CURP con asesor, la cuenta se liga sola a él.

## [1.13.0] - 2026-11-09

### Agregado
- El acreditado que se registró sin código puede ligar después su «código de asesor» desde la app (`PUT /api/v1/acreditado/auth/codigo-asesor`), solo si aún no tiene asesor.
- El asesor recibe aviso (push y panel) cuando alguien crea su cuenta con su código QR, aunque todavía no pida asesoría. Nuevo `GET /api/v1/acreditados-qr` con sus registrados y en qué paso van (solo registrado, pidió asesoría, con expediente).
- El payload del acreditado incluye el teléfono de su asesor para llamar o escribir por WhatsApp desde la app.
- Conflicto de asesor (prospecto con asesor que se registra con el QR de otro): queda marcado en el prospecto, los super_admin reciben aviso y lo resuelven desde Prospectos → «Resolver conflicto», con filtro «Conflicto de asesor».
- Tiempo de respuesta: se guarda cuándo el prospecto deja de estar en «nuevo». «Rendimiento de QR» muestra respuesta media en horas y prospectos sin atender por asesor y por medio.
- Alerta diaria (9 AM) al asesor y a los super_admin por prospectos asignados que siguen en «nuevo» después de 24 h; se repite cada 2 días mientras sigan así.
- Acreditados en el panel: columnas «Asesor (QR)» y «Seguimiento», filtros por asesor y por «solo registrado / pidió asesoría».

## [1.12.3] - 2026-11-09

### Cambiado
- API móvil: un usuario que es gestor y también asesor (o super_admin) ya puede usar las dos APIs desde la app; el bloqueo de la API del asesor aplica solo a quien es únicamente gestor. Necesario para cambiar de interfaz en la app 2.10.0 sin cerrar sesión.

## [1.12.2] - 2026-11-09

### Cambiado
- Códigos QR: el medio por defecto ahora es «Todos los medios», para que cada asesor tenga un solo QR que se imprime en lona, tarjeta o volante. Sigue siendo posible crear otro QR del mismo asesor con un medio específico cuando se quiera medir por separado.

## [1.12.1] - 2026-11-09

### Agregado
- CRM → «Rendimiento de QR»: embudo de los QR impresos (escaneos, registros, solicitudes, expedientes y conversión) por asesor y por medio, con gráfica semanal y filtros de fechas, asesor y medio. El asesor solo ve lo suyo.

## [1.12.0] - 2026-11-09

### Agregado
- CRM → «Códigos QR»: un QR por asesor y por medio (lona, tarjeta, panfleto, anuncio) para la publicidad impresa. Se descarga en PNG, SVG (imprenta, lonas) y PDF con el código en texto grande. Cada fila muestra el embudo: escaneos, registros en la app, solicitudes y expedientes.
- Liga corta `/a/{codigo}`: cuenta el escaneo y manda a Play Store (con `referrer` del asesor) o App Store según el celular; desde computadora o con la tienda sin configurar va a «Descargar app» mostrando el código.
- El acreditado puede escribir su «código de asesor» al crear la cuenta en la app (requiere app 2.10.0). Queda ligado al asesor y su solicitud de asesoría nace asignada a él con origen «QR impreso». Si el prospecto ya tenía otro asesor, no se pisa: se agrega una nota para que admin decida.
- API pública `GET /api/v1/acreditado/codigo-asesor/{codigo}` para que la app confirme el nombre del asesor mientras se teclea el código.
- El asesor ve en el panel solo sus QR y puede descargarlos; crear, editar y borrar es de super_admin.
- Atribución automática de la instalación (fase 2): `POST /api/v1/acreditado/atribucion` cruza la instalación nueva con los escaneos de las últimas 48 h (misma IP, plataforma, versión del sistema y modelo). Si es ambiguo no adivina. Cada escaneo se atribuye una sola vez. El registro guarda cómo llegó el código (tecleado, Play Store o huella) y la columna «Registros» del panel muestra cuántos se detectaron solos.

- La liga del QR abre la app directo si ya está instalada: el dominio publica `/.well-known/apple-app-site-association` y `/.well-known/assetlinks.json`. El Team ID de Apple y la huella SHA-256 de Google Play se capturan en Panel → App móvil.

### Corregido
- Crear cuenta de acreditado sin CURP ya no falla con error 500.

## [1.11.1] - 2026-11-06

### Cambiado
- Blog «Infonavit vs Fovissste»: nuevo título y descripción para buscadores, tabla comparativa al inicio y preguntas frecuentes. La dirección del artículo no cambia.
- `/propiedades` queda con `noindex, follow` mientras no haya propiedades en venta, y vuelve a indexarse sola al publicar la primera.

### Agregado
- Estilos de tabla para el contenido del blog.

### Importante
- Requiere la migración `mejorar_seo_post_infonavit_vs_fovissste`, que actualiza el artículo en la base de datos.

## [1.11.0] - 2026-11-06

### Agregado
- Encargos de gestor: nuevo estado **Por validar**. El gestor avisa con «Ya terminé» que entregó todo (`POST /v1/gestor/encargos/{id}/entregar`) y puede reabrir el encargo si olvidó algo (`POST /v1/gestor/encargos/{id}/reabrir`). Los super_admin reciben aviso en ambos casos.
- Recordatorio a los super_admin de los encargos entregados sin validar: comando `encargos:recordar-validacion`, de lunes a viernes a las 9 am de México, a los 2 días de la entrega y luego cada 2 días.

### Cambiado
- Un encargo ya no se cierra solo al validar lo subido: se termina únicamente si el gestor tocó «Ya terminé» y todo está validado. Antes, validar el primer documento podía cerrarlo y el gestor ya no podía subir los demás.
- Rechazar un documento de un encargo por validar se lo regresa al gestor (En trámite) para que lo vuelva a subir.

### Importante
- Requiere la migración `add_por_validar_to_encargos_gestor` y la app con el botón «Ya terminé»: con una versión anterior de la app, los encargos no se pueden cerrar.

## [1.10.4] - 2026-11-04

### Corregido
- Mapa de anuncios en la app: cada asesor solo ve los anuncios que él colocó; antes veía los de todos los asesores. El super_admin sigue viendo los de todos (incluidos los retirados).

## [1.10.3] - 2026-11-04

### Cambiado
- El panel ya no muestra en el menú «WhatsApp Configuración» ni «Flujo del Chatbot» (y sus secciones en «Ayuda y Tutorial»), porque por ahora no se usan. No se borró nada: la configuración se conserva y basta con quitar el ocultamiento para volver a mostrarlas.

## [1.10.2] - 2026-11-04

### Agregado
- Presentaciones de la app (paso 4 de Primeros pasos) en `public/presentaciones`: video y PDF de «Crédito Infonavit paso a paso» y de «Tu crédito Fovissste, explicado». Ya viajan con el despliegue; antes había que subirlas a mano.

## [1.10.1] - 2026-11-04

### Corregido
- La ruta del asesor usa el día y la hora de México: una visita después de las 6 pm ya no aparece en la ruta del día siguiente y las horas ya no salen 6 horas adelantadas (app y panel).
- Las mayúsculas respetan los acentos: el servicio del prospecto se ve «CRÉDITO FOVISSSTE» (antes «CRéDITO»), igual en el panel y en el contrato en Word.

## [1.10.0] - 2026-11-03

### Agregado
- Nuevo rol **gestor**: la persona que hace los trámites en las dependencias públicas. Lo crea el administrador en Usuarios; entra al panel y a la app y solo ve los expedientes que le envían.
- **Enviar a gestor**: en el expediente (pestaña Gestores o botón de arriba) el super_admin elige al gestor, qué tramitar, la fecha de entrega, los documentos que verá y qué datos del expediente comparte. Un expediente puede tener varios gestores a la vez.
- **Revisión de ida y vuelta**: el gestor revisa cada documento y marca los incorrectos con una nota; el administrador sube el correcto desde "Corregir y reenviar" y el gestor solo revisa lo que cambió. Con todo correcto empieza el trámite.
- El gestor sube lo que tramita (PDF, Word o imagen) y el administrador lo valida o rechaza en Documentos; el encargo se cierra solo cuando todo está validado. Historial de cada vuelta.
- Avisos en la campana del panel y en la app: al gestor cuando le envían o regresan un expediente y cuando le validan o rechazan algo; a todos los super_admin cuando el gestor marca documentos mal, empieza el trámite o sube un documento.
- Instrucciones claras para el super_admin (pestaña Gestores) y para el gestor (su página "Mis expedientes").

### Cambiado
- El logo del panel lleva al lado "Consultoría / Inmobiliaria" en dos renglones.
- "Configuración CRM" y "API Móvil" van al final del menú y siempre inician cerrados.

### Seguridad
- Un gestor no puede usar la API del asesor (crear prospectos, expedientes o contratos) aunque inicie sesión con el mismo login.

## [1.9.0] - 2026-11-03

### Agregado
- La app del acreditado puede adjuntar la captura del simulador oficial (Infonavit o Fovissste) al pedir que un asesor lo llame; la captura aparece en el prospecto igual que cuando la sube el asesor.

### Corregido
- Registrarse en la app con una CURP o un correo que ya tienen cuenta muestra un mensaje claro en lugar de un error técnico.

## [1.8.0] - 2026-11-01

### Agregado
- Páginas de servicio para posicionamiento en Google: avalúos inmobiliarios, crédito INFONAVIT y escrituración y gestoría (`/servicios/...`), con preguntas frecuentes, pasos del trámite, artículos relacionados y botón de WhatsApp.
- Páginas por zona de cobertura: Huejutla de Reyes, Pachuca (con Tula e Ixmiquilpan), Huasteca veracruzana y San Luis Potosí (`/consultoria-inmobiliaria/...`), para aparecer en búsquedas locales.
- Cada artículo del blog termina con una invitación a contratar el servicio relacionado con su categoría (avalúos, INFONAVIT o FOVISSSTE).
- Las páginas nuevas se incluyen en el sitemap y se enlazan desde el pie de página y desde las tarjetas de servicios de la portada.

### Cambiado
- La portada ahora lleva "Consultoría Inmobiliaria en Hidalgo | Crédito INFONAVIT, FOVISSSTE y Avalúos" como título y la palabra clave en el encabezado principal; el eslogan "Tu patrimonio, nuestra prioridad" se mantiene igual a la vista.
- El título de la página de propiedades ya no repite el nombre de la empresa, para que no compita con la portada en Google.
- Los títulos de los artículos del blog ya no llevan el sufijo "— Blog Inmobiliario".

### Corregido
- Entrar con `www.` redirige de forma permanente al dominio sin `www`, para que Google no vea dos copias del sitio.
- El bloque de datos estructurados del proceso paso a paso generaba JSON inválido (números con cero a la izquierda).
- La dirección canónica de la portada ahora coincide con la que elige Google (con diagonal final).

## [1.7.0] - 2026-10-30

### Agregado
- Oficio de "Regresión de fases" para FOVISSSTE (AT'N Hipotecaria Hogar) en cada contrato generado: lleva los nombres del acreditado y del obligado solidario, la ciudad y la fecha; el número de crédito se llena a mano. Se ve en el panel ("Regresión de fases (PDF)" en Contratos generados) y en la app.

### Cambiado
- Pagaré con el formato nuevo: incluye datos del deudor (nombre, domicilio e INE con clave de elector), del aval (el obligado solidario), lugar y fecha de suscripción, el acreedor y su domicilio de pago, y espacio para dos testigos. El importe, el vencimiento, el % de intereses mensual y las firmas se llenan a mano. Aplica al PDF y al Word del panel y al pagaré de la app.

## [1.6.1] - 2026-10-26

### Corregido
- Los roles con permiso de contratos (por ejemplo "Contratos") ya no ven "403 Prohibido" al entrar al panel: aterrizan en "Contratos generados", pueden verlos y descargar el pagaré y el Word. Cada rol llega a la primera sección que tiene permitida.

## [1.6.0] - 2026-10-26

### Agregado
- App móvil: el pagaré de cada contrato generado se puede ver y compartir desde el historial de contratos, también en contratos anteriores; el servidor lo arma con los datos del contrato.

### Corregido
- Pagaré en PDF del panel (contratos generados y expedientes): ya no sale pegado a las orillas de la hoja; ahora lleva márgenes como el de la app y cabe en una sola página.

## [1.5.2] - 2026-10-26

### Cambiado
- Panel: la página "Contratos para clientes" ahora se llama "Configuración de contrato" (en el menú, en su título y en la Ayuda).

## [1.5.1] - 2026-10-14

### Corregido
- Sitio público: al cambiar de página el logo del menú ya no aparece gigante por un instante antes de ajustarse; ahora conserva su tamaño desde que carga.

## [1.5.0] - 2026-10-14

### Cambiado
- Sitio público: la opción "Propiedades" del menú (escritorio y móvil) y su entrada en el sitemap solo aparecen si hay al menos una propiedad en venta; al vender, ocultar o eliminar la última desaparece sola.
- **Correos renovados con el diseño del sitio:** confirmación de contacto, aviso de nuevo contacto, carpeta del expediente, reporte de gestión, solicitud de testimonio, mensajes masivos y restablecimiento de contraseña (asesores, acreditados y panel) ahora comparten la cabecera oscura con dorado, títulos grandes, tarjetas redondeadas, botones tipo píldora y un pie con el lema y la cobertura. Se ven bien en celular.
- **PDF del reporte de gestión rediseñado** con la misma imagen: cabecera oscura con el escudo y el dorado, título grande, tarjetas con las cifras del período, secciones con barra dorada, tablas con encabezado oscuro y pie con el lema.
- En los correos de contacto el servicio se muestra con su nombre completo ("Crédito FOVISSSTE" en lugar de "Fovissste").

### Corregido
- **Logo en los correos:** antes se cargaba desde la dirección pública del sitio, así que no se veía en pruebas locales, en staging ni cuando el cliente de correo bloquea imágenes remotas. Ahora viaja incrustado dentro del mensaje (en una copia liviana de 256 px) y siempre se ve; si no hay logo configurado se usa el escudo de respaldo.

## [1.4.1] - 2026-10-14

### Corregido
- Sitio público: la barra inferior del pie de página (derechos reservados, descargar app, aviso de privacidad) no se veía porque el pie quedaba mal cerrado cuando hay redes sociales configuradas; ahora se ve sobre fondo oscuro y legible.
- Sitio público: en "El proceso paso a paso" la línea solo cubría la primera fila de pasos y no se llenaba completa; ahora cada fila tiene su línea y se llena con el scroll.

## [1.4.0] - 2026-10-14

### Cambiado
- **Sitio público renovado con animaciones e interacciones estilo Apple:** inicio a pantalla completa con titular que entra palabra por palabra, fondo con zoom lento y parallax, y contenido que se aleja y se desvanece al hacer scroll; barra de navegación de vidrio esmerilado que se compacta al bajar; secciones que aparecen con desenfoque y escala; tarjetas con inclinación 3D y luz que sigue al cursor; línea de tiempo del proceso que se llena con el scroll; botones tipo píldora con efecto magnético; barra de progreso de lectura; cifras que cuentan al entrar en pantalla; y transición suave entre páginas. Aplica al inicio, FOVISSSTE, propiedades, blog, descarga de la app y demás páginas. Se respeta la preferencia de "reducir movimiento" del sistema.

## [1.3.0] - 2026-10-14

### Agregado
- **Documento faltante:** un administrador puede pedir al acreditado un documento que faltaba, aunque los demás ya estén validados, escribiendo una nota que explica cuál es (desde el expediente en la app o desde la tabla de documentos del panel). El acreditado recibe una notificación y ve el aviso en Mi Trámite; mientras no lo suba, el trámite sigue "En revisión", y al subirlo el administrador debe validarlo. El administrador ve en la app también los expedientes ya completos para poder hacerlo. Se puede pedir al acreditado o al asesor (si el acreditado no usa la app, siempre al asesor, que recibe la notificación y el aviso en el expediente).
- **Carpeta por correo:** solo se puede enviar cuando un administrador validó todos los documentos del expediente y no queda ningún documento solicitado pendiente.

### Corregido
- Documentos del acreditado: ahora solo ve los de su sección (los del vendedor o la vivienda no) y, si el asesor ya subió su INE, la que suba él se numera ("INE (2)") en lugar de quedar con el mismo nombre. Iniciar un expediente desde la cola de sincronización (sin señal) también evita duplicados.
- Documentos del acreditado: al subir varios del mismo tipo (por ejemplo los 3 talones de pago) cada uno se guardaba encima del anterior y solo quedaba el último; ahora se conservan todos ("Talón de pago", "Talón de pago (2)"…). Solo se reemplaza el que un administrador rechazó o el que se pidió como faltante, y el archivo nuevo vuelve a revisión.
- Documentos: al reemplazar o volver a subir un documento ya validado, seguía marcado como validado aunque el archivo era otro; ahora regresa a revisión y se borra el archivo anterior.
- Expedientes: iniciar el expediente de un prospecto dos veces (doble toque o reintento por mala señal) creaba dos; ahora se devuelve el abierto. El expediente guarda el correo, CURP y teléfono del prospecto para ligarlo después con su cuenta de acreditado.
- Documentos subidos desde la app del acreditado: la subida respondía con error 500 al avisar al asesor (el archivo sí se guardaba, pero la app mostraba que falló). Ahora termina bien y el aviso lo dice sin asumir quién subió el documento.

### Cambiado
- App del acreditado: el trámite se muestra "En revisión" hasta que un administrador valida todos los documentos; entonces pasa a "En proceso" con el mensaje de que solo debe esperar a que su asesor lo contacte (si se rechaza o falta validar alguno, vuelve a "En revisión").
- Cuando un acreditado sube un documento desde la app, ahora se avisa con notificación push (y en la bandeja del panel) al asesor del expediente y a todos los administradores, que son quienes lo validan.
- App del acreditado: un expediente que el asesor abre en el panel para su prospecto (o con su correo) se liga solo a su cuenta y aparece en la app.
- App del acreditado: el perfil indica si ya envió su solicitud de asesoría (`solicitud_enviada`) para avisarle que ya está registrado.
- Prospectos: el "Servicio de interés" ahora es siempre Crédito FOVISSSTE (campo fijo, también en los prospectos existentes).

## [1.2.0] - 2026-10-13

### Agregado
- **Pagaré:** formato de pagaré (PDF y Word, basado en el documento oficial) llenado con nombre, domicilio y RFC del acreditado y la fecha del día. Disponible en el expediente (grupo Contratos) y en Contratos generados. Importe y vencimiento quedan en blanco.

## [1.1.0] - 2026-10-13

### Cambiado
- **Flujo simplificado:** el asesor solo registra prospectos y sube o escanea sus documentos desde la app; el expediente se crea solo con el primer documento. Se quitan las etapas, el estado y el seguimiento del trámite en la interfaz (los datos se conservan).
- **Panel:** los expedientes muestran cuántos documentos tienen y cuántos están **por capturar**; cada documento se marca como capturado. El menú muestra el total de expedientes. Los PDFs subidos se leen para prellenar datos, sin mover etapas.
- **Tableros y reporte de gestión** (diario, semanal, mensual) ahora miden prospectos, expedientes, documentos subidos y por capturar, por asesor. Se quitan el embudo por etapa, los expedientes sin movimiento y la exportación de KPIs.
- **Comisiones desactivadas:** sin menú, sin cálculo al cerrar, sin avisos ni endpoints (las tablas se conservan).
- **Avisos de validación:** al validar o rechazar un documento se avisa por push al asesor del expediente; al validar el último documento, el asesor recibe "Expediente completo". Los expedientes completos ya no se ven en la app (solo en el panel). El administrador puede pedir desde la app que le llegue por correo la carpeta del expediente (ZIP con enlace de 72 horas).
- **Contratos para todos los asesores:** cualquier asesor puede generar contratos desde la app (Inicio → Contratos) y ve solo los suyos; el administrador ve todos y es el único que edita la plantilla.
- **Validación de documentos:** solo un administrador valida o rechaza (con motivo) desde el panel o la app; el motivo ya no pisa la nota que identifica el documento. Los archivos del mismo tipo subidos juntos ya no se pisan.
- App del acreditado: su trámite aparece "En revisión".

## [1.0.0] - 2026-10-13

### Agregado
- Versionado del sistema: número en el archivo `VERSION`, historial en este CHANGELOG, y el panel muestra al pie del menú la versión, el commit y la fecha del despliegue. `/version.json` lo expone para monitoreo.
