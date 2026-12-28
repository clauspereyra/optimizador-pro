=== Optimizador Pro ===
Contributors: condimo
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.19.0
License: GPLv2 or later

Auditoría de velocidad, SEO, GEO, analítica y seguridad para WordPress, pensada para Elementor + Astra + LiteSpeed Cache.

== Qué hace ==

* Auditoría con un clic: servidor, caché de página, LiteSpeed Cache, addons de Elementor, fuentes, imágenes, LCP, robots.txt, sitemap, schema, llms.txt, GA4/GTM duplicados y seguridad básica. Los hallazgos se ordenan por impacto y cada uno explica cómo solucionarlo.
* Botón "Arreglar" para los problemas que se pueden resolver de forma segura (todo reversible).
* PageSpeed Insights integrado (móvil y escritorio, Core Web Vitals reales y de laboratorio).
* Optimizaciones: emojis, oEmbed, Dashicons, Heartbeat, revisiones, preload de la imagen LCP, preconnect, GTM (normal o retrasado), miniaturas WebP, límite de tamaño de imágenes, robots.txt recomendado, limpieza del sitemap, schema de empresa, llms.txt, XML-RPC, enumeración de usuarios y editor de archivos.
* No minifica ni combina CSS/JS: eso lo hace LiteSpeed Cache. El plugin está pensado para complementarlo sin chocar.

== Instalación ==

1. Hacé un backup del sitio.
2. Plugins → Añadir nuevo → Subir plugin → elegí optimizador-pro.zip → Instalar → Activar.
3. Menú "Optimizador" → "Analizar el sitio".
4. Empezá por los problemas de impacto crítico y alto. Después de cada cambio, purgá la caché y volvé a analizar.

== Changelog ==

= 2.19.0 =
* Nuevo: "Qué frena el puntaje", en Velocidad → PageSpeed. Dice cuántos puntos se pierden en cada métrica, por qué, qué plugin, archivo o servicio lo causa y qué activar para arreglarlo.
* Nuevo: se puede medir cualquier página, no solo el inicio, y compara con la medición anterior.
* Arreglo: el elemento principal (LCP) no aparecía con el informe actual de Google (Lighthouse 13).

= 2.18.1 =
* Arreglo: el límite de visitas del firewall guardaba un archivo por visitante y podía agotar los inodos del hosting. Ahora usa menos de 200 archivos en total, y los viejos se borran solos después de actualizar.
* Nuevo: Espacio muestra y borra esos contadores viejos.

= 2.18.0 =
* Nuevo: pestaña Base de datos, en Herramientas. Limpia revisiones viejas, borradores automáticos, spam, papelera, pingbacks, datos huérfanos, datos temporales, tareas viejas y carritos vencidos. Los pedidos de WooCommerce no se tocan.
* Nuevo: compacta las tablas, pasa las MyISAM a InnoDB y muestra qué opciones se cargan en cada visita.
* Nuevo: copia la base antes de limpiar y se puede dejar automático por semana o por mes (viene apagado).

= 2.17.0 =
* Nuevo: pestaña Espacio, en Herramientas. Mide lo que ocupa la cuenta y cuántos archivos (inodos) tiene, muestra las carpetas y archivos más pesados y libera lo que se puede borrar: cachés, registros, restos de actualizaciones y copias viejas.
* Nuevo: con los límites de tu plan cargados, mide una vez por semana y avisa por correo al pasar el 85%.
* Nuevo: opción para borrar la copia completa del servidor cuando ya está guardada afuera.
* Arreglo: si el hosting se quedaba sin espacio, una copia de seguridad podía quedar rota y figurar como buena. Ahora se detecta, se borra y se avisa.
* Arreglo: los pedazos de una copia cortada quedaban ocupando lugar para siempre.
* Cambio: antes de actualizar o copiar se prueba que haya espacio de verdad. Si no hay, no se empieza.

= 2.16.0 =
* Arreglo: en algunos hostings la pestaña Seguridad mostraba "Not Found". Su filtro cortaba la página por los fragmentos de código sospechoso que lista el escáner. Ahora viajan codificados.
* Nuevo: pestaña Actualizaciones. Plugins y temas automáticos, a mano o congelados, en general y uno por uno; WordPress solo con parches, con todo o nunca; hora y días en que corren.
* Nuevo: "¿Algo bloquea las actualizaciones?" muestra qué las frena y quién lo puso (hosting, plugin, tema o wp-config.php) y permite destrabarlo.
* Nuevo: actualizar WordPress con red. Copia la base, revisa el sitio y reinstala la versión anterior si algo se rompe.
* Nuevo: pestaña Ingreso. Diseño propio de la pantalla de ingreso con vista previa, ingreso con Google y duración de la sesión.
* Cambio: el límite de intentos, los dos pasos y la dirección propia pasaron de Seguridad a Ingreso.

= 2.15.0 =
* Nuevo diseño del panel: encabezado con el puntaje general del sitio, menú con íconos, tarjetas más claras y las opciones sí/no como interruptores en todas las pantallas. La tipografía y los íconos vienen con el plugin (no se piden a ningún servicio externo) y solo se cargan en esta pantalla.
* Nuevo: en Optimizaciones se filtra por nombre y por encendidos o apagados, y el botón Guardar queda siempre a la vista con la cantidad de cambios sin guardar.
* Mejora: el buscador de funciones lleva al interruptor exacto.
* Mejora: en el celular se ven las 6 secciones juntas y las tablas anchas ya no se salen de la pantalla.

= 2.14.0 =
* Nuevo: "Velocidad de tus visitantes reales" en PageSpeed. Mide LCP, INP y CLS en el navegador de cada persona, muestra por qué páginas conviene empezar y qué plugin traba la página al tocarla. Sin cookies ni datos personales. Viene apagado.
* Nuevo: "Complementos por página" en Peso. Deja de cargar el CSS y JS de un plugin en las páginas donde no se usa. Primero se prueba (solo lo ve el administrador) y después se publica. Si la página se edita, la regla se pausa sola.
* Cambio: el menú pasa de 23 pestañas a 6 secciones, con un buscador de funciones. No se quitó nada y las direcciones de siempre siguen funcionando.

= 2.13.0 =
* Nuevo: "Actualizar con red de seguridad" en Protección. Copia la base, guarda la versión anterior, actualiza de a uno y revisa la portada, el ingreso, la tienda, las últimas páginas y el panel. Si algo dejó de andar, repone la versión anterior sola, aunque el proceso se corte en el medio. Se puede volver a mano durante 14 días y se puede dejar automático de madrugada (viene apagado).
* Nuevo: comparación de plugins y temas con los originales de WordPress.org una vez por semana, con el Vigilante semanal encendido. Avisa por correo si hay algo distinto y repone el original con un clic. Antes era manual y no miraba los temas.
* Nuevo: aviso si alguien del equipo usa una contraseña filtrada en otros sitios, y dos pasos obligatorios para administradores con una semana de plazo. Vienen apagados.
* Seguridad: el firewall también revisa cookies y encabezados. En IPv6 bloquea la red entera y no una sola dirección.
* Seguridad: una cuenta con dos pasos ya no puede ingresar solo con la contraseña por la API (REST, JWT o GraphQL). Las contraseñas de aplicación siguen funcionando.
* Seguridad: la regla de uploads cubre archivos como foto.php.jpg; /author/nombre/ da 404 si ese usuario no publicó nada; el escáner revisa el propio plugin contra su firma y la carpeta privada.
* Cambio: HSTS empieza en 5 minutos y llega a un año en 30 días. Los sitios que ya lo tenían siguen igual.
* Corregido: Vigilancia mostraba apagada la protección del ingreso en sitios donde estaba encendida por defecto.

= 2.12.0 =
* Nuevo: "Copias fuera del servidor" en Protección. Cada copia sale cifrada (AES-256) a un repositorio privado de GitHub o a un almacenamiento S3 (Backblaze B2, Cloudflare R2, Amazon): la base todos los días y el sitio completo una vez por semana. Se guardan las últimas y una completa de cada uno de los últimos 3 meses. Viene apagado.
* Nuevo: restaurar.php. Un solo archivo que rehace el sitio aunque WordPress ya no exista: comprueba que la copia no esté alterada, instala un WordPress limpio de la misma versión, repone archivos y base, aparta lo que había y se borra solo. Pide la clave de recuperación, que se muestra al activar las copias: guardala fuera del sitio.
* Nuevo: botón para comprobar que la última copia externa se puede abrir de verdad. Si una copia deja de salir, llega un aviso por correo.
* Corregido: en sitios con páginas de Elementor muy grandes, la copia de la base podía generar órdenes que MySQL rechaza al restaurar. Ahora se cortan por peso.
* Corregido: después de activar el plugin por WP-CLI, la primera orden siguiente se cancelaba sin aviso.

= 2.11.0 =
* Nuevo: imagen principal automática (LCP). El plugin aprende de las primeras visitas cuál es la imagen más grande de cada página (también los fondos de Elementor), por separado en celular y computadora, la carga primero y le saca la carga diferida. Optimizaciones → Rendimiento.
* Nuevo: "IA: permitir buscar y citar, no entrenar". Cierra en robots.txt a los robots de entrenamiento (GPTBot, ClaudeBot, Google-Extended, CCBot y otros) y deja entrar a los que buscan y citan. Optimizaciones → GEO.
* Nuevo: AVIF con WebP de respaldo. En la prueba con fotos reales pesó la mitad que WebP con la misma calidad. Necesita que el servidor lea .htaccess y sepa crear AVIF; no se ofrece detrás de Cloudflare. Optimizaciones → Imágenes.
* Nuevo: tienda WooCommerce en Medición (ver producto, agregar al carrito, iniciar pago y comprar) para Analytics, Meta y Tag Manager. La compra sale también desde el servidor cuando se confirma el pago, con el mismo identificador para que Meta la cuente una vez. Viene apagado: si otro plugin ya manda las compras, elegí uno solo.
* Nuevo: ficha de producto más completa para buscadores (marca, vendedor, categorías en las migas) y presente también en plantillas de Elementor que no la publicaban. Se corrigen las migas duplicadas con WooCommerce. No actúa si hay un plugin de SEO.
* Nuevo: "Dominios externos que carga el sitio (CSP)" en Protección: avisa si aparece un dominio desconocido que carga código o recibe datos. Solo reporta, no bloquea.
* Rendimiento: en una visita común ya no se leen los archivos de los módulos apagados (en una instalación recién activada, de 22 archivos y 580 KB a 3 archivos y 98 KB).
* Corregido: la calidad elegida en "Calidad JPEG/WebP" no se respetaba al crear las WebP (WordPress usaba la suya, 86). Las copias ya hechas no cambian.
* Corregido: tres interruptores (carrito de WooCommerce, IndexNow y visitas desde IA) no se veían en la lista de cambios del modo prueba.

= 2.10.0 =
* Rendimiento: la lista negra (Spamhaus y StopForumSpam) ya no se carga entera en cada visita (1,4 MB y unos 15 MB de memoria). Ahora vive en un archivo binario y se busca directamente en el archivo.
* Rendimiento: el bloqueo de envíos por país ya no frena WooCommerce (pago, carrito, envíos), y la consulta del país tarda como mucho 2,5 s (antes hasta 6 s).
* Rendimiento: las visitas que se mandan a Meta por el servidor (API de conversiones) van en lotes cada 5 minutos, en vez de un pedido extra y 3 escrituras en la base por cada vista.
* Rendimiento: las opciones del plugin que se leen en cada visita se piden en una sola consulta (antes eran hasta 16).
* Rendimiento: bajo ataque, los registros del firewall, de los 404 y de las redirecciones se escriben como mucho 20 a 30 veces por minuto, así no saturan la base de datos.
* Optimizaciones: si una página tiene un HTML tan grande que una optimización no se puede aplicar (por ejemplo, ocultar correos), el panel lo avisa en vez de fallar en silencio.
* Optimizaciones: si una expresión regular falla por un script en línea enorme, el paso se reintenta apartando ese script, así por ejemplo los correos se ocultan igual.
* Compatibilidad: PHP 8.1 a 8.4 (html_entity_decode y fputcsv con parámetros explícitos). La exportación CSV de Registros también neutraliza celdas que empiezan con tabulador, retorno o |.
* Actualizaciones: los sitios leen un update.json de cada Release, sin pasar por la API de GitHub (que en hosting compartido se agota). La ventana "Ver detalles" muestra la descripción y la fecha.

= 2.9.1 =
* Seguridad: las actualizaciones van firmadas. Cada sitio revisa la firma (Ed25519) y que ningún archivo esté cambiado, de más o de menos, antes de instalar. Aunque alguien tomara la cuenta de GitHub, no puede publicar una versión que los sitios acepten.
* Seguridad: la verificación en 2 pasos tiene un tope de 10 códigos por hora por cuenta, sin importar cuántas veces se escriba la contraseña. Pasado el tope, la cuenta se traba una hora y se le avisa por email al dueño. Para desactivarla o regenerar códigos hace falta un código válido.
* Seguridad: el límite de intentos de ingreso viene encendido.
* Seguridad: la dirección propia de ingreso ya no se revela por /login, /admin, wp-signup.php, wp-activate.php ni por el aviso de cerrar sesión; wp-login.php muestra la página 404 del sitio, sin redirigir.
* Seguridad: el firewall ya no acepta una IP privada o local desde encabezados (CF-Connecting-IP: 127.0.0.1 salteaba todo), y la prueba del panel usa un token de un solo uso.
* Seguridad: "Direcciones que no se revisan" y el bloqueo por país miran solo la ruta, no la parte después de "?".
* Seguridad: la caché de páginas no les entrega copias a las IP bloqueadas, repite los encabezados de seguridad, solo guarda el dominio del sitio, ignora X-Forwarded-Proto del visitante y no cachea direcciones con caracteres inválidos.
* Seguridad: deshacer un cambio de seguridad (cuarentena, núcleo reparado, tareas borradas, blindaje, caché) pide el mismo permiso que hacerlo; "Deshacer todo lo de hoy" ya no los incluye.
* Seguridad: el Guardián de correos no retiene ni guarda enlaces para cambiar contraseñas; se borran los que quedaron en el registro.
* Seguridad: la base de datos por email va en un zip con contraseña (se ve en el panel); descargar copias pide el mismo permiso que crearlas; las copias automáticas se pausan si la carpeta privada queda expuesta.
* Seguridad: en multisitio, prender o apagar la caché pide permisos de superadministrador.
* Seguridad: si la clave de Turnstile ya no se puede leer, el panel lo avisa (antes dejaba pasar a todos sin decir nada).
* Interno: tareas de actualización entre versiones (opro_db_version).

= 2.9.0 =
* Las actualizaciones ahora salen de GitHub (github.com/clauspereyra/optimizador-pro): cada versión publicada ahí aparece sola en Plugins de todos los sitios, con el botón Actualizar de siempre.
* Sigue funcionando un update.json propio si se configura en Ajustes.

= 2.8.1 =
* Cambio: las preguntas frecuentes de AEO ya no se agregan al final de la página. Siguen publicándose en el schema FAQPage y se pueden mostrar donde quieras con el atajo [opro_faq].

= 2.8.0 =
* Nuevo: pestaña Imágenes. Cambia el nombre de los archivos de toda la biblioteca (IMG_1234.jpg → mezclas-a-medida-condimo.jpg) y escribe título, texto alternativo, leyenda y descripción, sin descargar ni volver a subir nada.
* Renombra el original, la versión -scaled, todos los tamaños, las copias editadas y las WebP/AVIF; corrige las direcciones en el contenido, Elementor (y su CSS), WooCommerce, widgets y opciones del tema; las direcciones viejas redirigen con 301.
* Propuestas gratis (nombre actual, título, página donde se usa la imagen, empresa y ciudad) o con IA (Claude mira cada imagen; muestra el costo antes). Lista editable con "no tocar" antes de aplicar.
* Al subir imágenes nuevas: nombre limpio y textos completos; opcionalmente, mejora con IA medio minuto después.
* Una sola imagen: campo "Nombre del archivo" en la ficha de Medios.
* Todo se puede deshacer (desde la pestaña o desde el historial general), por tandas.

= 2.7.0 =
* Auditoría completa (núcleo, velocidad y SEO) y sus correcciones.
* Nuevo: Consent Mode v2 de Google (Medición). Analytics, Tag Manager y el píxel de Meta esperan el consentimiento (solo para Europa o para todos) y se conectan con CookieYes, Cookiebot, Complianz, Real Cookie Banner o la WP Consent API.
* Redirecciones: al volver una página a su dirección anterior ya no queda un bucle; una página publicada tiene prioridad sobre una redirección vieja.
* Paso a https: antes de cambiar se comprueba que WordPress "vea" el https (evita el bucle infinito con Cloudflare Flexible o proxies) y se reconoce el https que avisan Cloudflare o el balanceador. Se corrigen todas las variantes de direcciones http, no solo la primera.
* Arreglar todo: la tarea nocturna actúa como el administrador que la activó (antes fallaban los arreglos con permisos); si una vuelta atrás no se puede completar, se avisa; los arreglos que no se pueden deshacer ya no dicen lo contrario; reparar el núcleo y el firewall piden permisos de seguridad.
* Actualizaciones: el paquete tiene que estar en el mismo dominio que el update.json y solo quien puede instalar plugins cambia la dirección. En multisitio, la caché de página solo la maneja el administrador de la red.
* Google Fonts: si una descarga falla ya no se reintenta en bucle (antes vaciaba la caché cada pocos minutos).
* Caché: vencimiento máximo de 12 horas (los nonces de WordPress vencen antes de 72), no se guardan páginas marcadas como privadas y se vacía cuando cambia el stock de WooCommerce. Deshacer muchos cambios vacía la caché una sola vez.
* Visitas de robots: se anotan en un archivo y pasan a la base cada 5 minutos (antes cada visita de Googlebot escribía en la base).
* ?opro_nodelay=1 también saca el diferido de JavaScript; los íconos de Elementor no se quitan en páginas con galería o lightbox; slick y el widget de video ya no cargan sus estilos en diferido.
* SEO: menos páginas tratadas como "basura" por error (servicios-24-7, nuevo-leon…); no se duplica el FAQPage con el acordeón de Elementor ni con Rank Math; las preguntas no se publican en páginas con contraseña; lector de robots.txt según RFC 9309; IndexNow avisa las bajas con la dirección real y no hace esperar al editor; Open Graph sin duplicar con Jetpack; dirección del token de Google fija.
* Contactos de WPForms y Fluent Forms bien contados; nuevas IA de origen: Mistral, Kagi, Copilot (copilot.com) y AI Studio.

= 2.6.0 =
* Nueva pestaña "Salud y visibilidad" (también en modo simple), con lo que miran las auditorías profesionales (Semrush, GeoMetrics, PageSpeed):
* Salud SEO de todo el sitio: pide cada página como un visitante y revisa enlaces internos rotos (con redirección sugerida y un botón), páginas con error, títulos y descripciones repetidos o faltantes, H1 faltante o repetido, páginas casi iguales, poco texto, enlaces internos con nofollow y títulos largos. Puntaje de 0 a 100. Las descripciones que faltan se escriben con un botón (se puede deshacer).
* ¿Los robots de IA pueden entrar?: revisa robots.txt (también el administrado por Cloudflare) y pide la home como GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot y Bingbot; si algo los frena, da los pasos para Cloudflare o el hosting. Arreglar todo lo avisa.
* Visitas desde IA y contactos por canal (sin cookies ni servicios externos): personas que llegan desde ChatGPT, Perplexity, Gemini, Copilot y otras; visitas de robots de IA; formularios, WhatsApp, teléfono y correo según de dónde vino la visita.
* Control mensual de presencia en IA: preguntas sugeridas con los datos de la empresa, enlaces para abrirlas en cada IA y registro de en cuáles aparece el negocio.
* Códigos de verificación de Google, Bing (el índice que usan ChatGPT y Copilot), Yandex, Meta y Pinterest.
* Informe mensual por correo para el cliente: velocidad, Google, IA, contactos, salud SEO, seguridad, mejoras aplicadas y pendientes (con vista previa y envío de prueba).
* Datos de la empresa: catálogo de servicios publicado en los datos estructurados (Service y OfferCatalog), con la ficha de cada servicio en su página.

= 2.5.0 =
* Ingreso: el límite de intentos venía apagado y nada lo proponía. Ahora "Arreglar todo" lo propone (sin riesgo, se puede deshacer, y la IP de quien lo aprueba queda en la lista blanca) y la auditoría lo marca como problema alto en lugar de recomendar otro plugin.
* Ingreso: límite también por usuario (si lo atacan desde muchas IP se bloquea un rato, salvo desde las IP donde el administrador ya ingresó) y bloqueo inmediato de quien prueba nombres de robot como "admin" o "test" que no existen en el sitio.
* Ingreso: Cloudflare Turnstile opcional en el formulario de ingreso y en "olvidé mi contraseña" (usa las claves del antispam).
* Ingreso: los fallos de contraseñas de aplicación (API) cuentan como intentos.
* Seguridad: con el encabezado X-Forwarded-For se toma la IP que agregó el proxy y no la primera de la lista (que el visitante puede inventar).
* Nuevo: IndexNow. Avisa al instante a Bing (y Yandex, Seznam, Naver) cuando se publica o cambia una página; el buscador de ChatGPT y Copilot usan el índice de Bing. No se activa si Rank Math o el plugin oficial ya lo hacen.
* Nuevo: precarga de la caché propia. Después de vaciarla se vuelven a generar de a poco el inicio, las páginas del menú y las últimas entradas.
* Nuevo: WooCommerce sin "cart fragments" fuera de la tienda (salvo que el visitante tenga productos en el carrito).
* Caché: una dirección con "%2e%2e" ya no puede armar una ruta fuera de la carpeta de caché; advanced-cache.php se renueva solo después de actualizar el plugin; deshacer un cambio vacía la caché.

= 2.4.0 =
* Respuestas (AEO): las preguntas frecuentes y el párrafo de respuesta ya no dependen de la API paga.
* "Proponer gratis (sin IA)": arma un borrador con las búsquedas reales de Search Console que son preguntas (cuánto cuesta, cómo, dónde…), las frases de la página que mejor las responden y los datos de la empresa (ubicación, zonas, cómo pedir presupuesto). No inventa datos.
* "Copiar pedido para mi Claude": copia el pedido completo con el texto de la página para pegarlo en el chat de Claude (sin gastar crédito de la API); la respuesta se pega en el plugin y las preguntas se cargan solas.
* Con la API: cada botón muestra el costo aproximado y pide confirmación antes de gastar.

= 2.3.0 =
* Nueva pestaña "Oportunidades" (también en modo simple).
* Búsquedas casi ganadas: con Search Console conectado, muestra las búsquedas en el puesto 4 a 20 y las bien ubicadas con pocos clics (sin las de tu marca), cuántos clics por mes se podrían sumar y qué hacer en cada página (título, descripción, una sección o una pregunta frecuente).
* Enlaces internos: páginas que nadie enlaza (ni el menú ni otras páginas) y frases de una página que podrían enlazar a otra. Lee Elementor y el contenido; no cambia textos.
* Contenido para actualizar: páginas importantes con más de un año sin cambios, ordenadas por clics.
* Google Maps: lista de control (datos de la empresa, teléfono y ciudad visibles en la home, perfil en los datos estructurados, enlace de reseñas), guardado del enlace de la ficha (se suma a sameAs, deshacible) y del enlace para pedir reseñas, con mensaje listo para WhatsApp. Pasos para el Perfil de Empresa, incluidas las reglas de Google sobre reseñas.
* Arreglar todo: avisa de búsquedas casi ganadas, páginas sin enlaces y falta del enlace de reseñas (negocios locales).
* Corrección: comentario de traducción fuera de lugar en la 2.2.0.

= 2.2.0 =
* Nueva pestaña "Respuestas (AEO)": revisa cada página (respuesta directa al principio, preguntas frecuentes, títulos en forma de pregunta, cantidad de texto, descripción, fecha de actualización y datos estructurados) y le da un puntaje de 0 a 100. Lee páginas de Elementor (títulos, textos y acordeones), de bloques y clásicas.
* Preguntas frecuentes por página: se cargan a mano o las propone Claude leyendo la página (sin inventar precios ni datos). Nada se publica sin que lo revises y toques "Guardar y publicar". Se muestran al final de la página con el estilo del tema (o donde pongas el atajo [opro_faq]) y se publican con el marcado FAQPage. Se pueden deshacer.
* Párrafo de respuesta directa propuesto con IA, para copiar y pegar al principio de la página (no toca el diseño).
* Datos estructurados: "speakable" en la home y en las páginas (qué leen los asistentes de voz), la home como WebPage con fecha de actualización, y un solo FAQPage por página (si un plugin de SEO o un código conservado ya publica uno, no se duplica).
* llms.txt: suma una sección de preguntas frecuentes con las respuestas cargadas.
* Arreglar todo: avisa cuando el puntaje AEO promedio es bajo, con los pasos.

= 2.1.3 =
* Pasar códigos de SEO/GEO al plugin sin perder nada: antes de desactivar un código, el plugin lee sus datos estructurados y etiquetas meta, dice qué ya genera y conserva lo que no (horarios, servicios, preguntas frecuentes, fundador, especialidades, etiquetas de geoposicionamiento, og:image:width, etc.), que se sigue publicando dentro de sus propios datos, en un solo bloque. Si el código tiene además otras cosas (scripts, HTML), no se desactiva solo.
* "Recuperar lo que se dejó de publicar": para los códigos que versiones anteriores desactivaron, vuelve a publicar lo extra que tenían.
* Etiquetas de geoposicionamiento propias (geo.position, ICBM, geo.placename, geo.region) con los Datos de la empresa.
* Códigos repetidos con el mismo contenido: se propone apagar la copia; y al pasar un código al plugin también se apagan sus copias exactas.
* Textos alternativos con IA (opcional): con una clave de API de Anthropic (Ajustes → Inteligencia artificial), Claude mira cada imagen y escribe su texto alternativo en español, de a tandas cortas y con deshacer. No se aplica nunca solo (tiene costo).
* Arreglo: la revisión después de un cambio ya no avisa "Google Analytics dejó de cargar" cuando Analytics se carga desde Tag Manager.

= 2.1.2 =
* Medición duplicada: el mismo problema ya no aparece 3 o 4 veces en "Arreglar todo"; queda una sola propuesta que dice qué códigos se apagan y qué queda funcionando (Tag Manager una vez y Analytics dentro de Tag Manager).
* Al arreglarlo, si Tag Manager estaba "retrasado" pasa a carga normal: así Google lo detecta cuando revisa el sitio y se cuentan también las visitas cortas.
* La revisión antes y después ya no confunde "Analytics no está escrito en la página" con "Analytics dejó de cargar" cuando está configurado dentro de Tag Manager (antes el arreglo se podía deshacer solo sin motivo).

= 2.1.1 =
* Firewall: los buscadores y las vistas previas de redes y mensajería (Google, Bing, LinkedIn, Facebook/Meta, WhatsApp, Telegram, X/Twitter, Slack, Pinterest, monitores de disponibilidad) ya no se toman como bots abusivos aunque usen librerías genéricas (LinkedIn se frenaba por "Apache-HttpClient" y no se veía la vista previa al compartir). Las reglas contra ataques les siguen aplicando.
* Rastreadores de SEO secundarios (PetalBot, MJ12, DotBot, BLEXBot…) se anotan aparte, como "no es un ataque", y no bloquean la IP.
* La prueba del botón "Probar el firewall" se registra como prueba, no como ataque.
* Antispam: solo las señales claras de bot (sin pasar por la página, campo trampa, códigos de foro, correo descartable o inexistente, etc.) suman para bloquear la IP en todo el sitio. Repetir un mensaje o mandar varios seguidos frena ese envío pero ya no deja a la persona sin poder entrar al sitio.

= 2.1.0 =
* IP del visitante a prueba de trampas: el encabezado de proxy (Cloudflare, X-Forwarded-For) solo se cree si el pedido viene de Cloudflare o de un proxy del propio hosting; si no, se usa la IP de conexión (nadie puede inventar su IP para esquivar bloqueos o hacer bloquear a otro). Aviso en el Firewall si el ajuste no corresponde.
* Riesgo de desindexación: el Piloto avisa si la home responde con la pantalla anti-bots del hosting, con código 202 o con "X-Robots-Tag: noindex", con los pasos para verificarlo en Search Console y el mensaje listo para el hosting.
* Correos descartables: de 55 a más de 10.000 dominios (lista pública CC0, incluye subdominios).
* Nueva regla: rechazar correos cuyo dominio no existe o no puede recibir mails (consulta MX/A del DNS, con resguardo si el servidor no puede consultar el DNS).
* La ficha antispam cambia cada semana (acepta las 2 anteriores por la caché): un bot que la copia no la puede reusar para siempre.
* Privacidad y licencias: texto sugerido para la Política de privacidad (Ajustes → Privacidad) con la cookie técnica y los servicios externos que se usan; aviso de que la API gratuita de Google Safe Browsing es de uso no comercial.

= 2.0.2 =
* Pestaña "Registros" (visible también en modo simple): ataques del firewall e IPs bloqueadas, spam frenado, correos enviados y retenidos, avisos de seguridad, ingresos, actividad, cambios de archivos y cambios hechos por el plugin, en una sola lista por fecha. Contadores por categoría, filtros por tipo, período (24 h a todo) y búsqueda por IP, correo, país o palabra; clic en una IP para ver todo lo de esa IP.
* Descarga para Excel (CSV con ";" y acentos correctos) de lo que se está viendo.

= 2.0.1 =
* Antispam: 4 reglas nuevas armadas con el spam real que llegaba a un sitio: códigos de foro ([url=], [b], [center]…), Gmail disfrazado con 3 o más puntos, empresa o nombre iguales al correo, y teléfono de un país no permitido (opcional: con +código solo acepta los países de la lista y frena el formato ruso de 11 dígitos que empieza con 8). Funcionan en los formularios y en el Guardián de correos.

= 2.0.0 =
* Modo simple (por defecto): solo se ven Arreglar todo, Protección, Medición y Ajustes. "Modo experto" muestra todas las pestañas (se guarda por usuario).
* Más arreglos automáticos que antes eran "a mano": H1 de la home (convierte el primer título, con deshacer), descripción para Google (la escribe con los datos de la empresa o el contenido, en Yoast, Rank Math u Optimizador Pro), ocultar imágenes de relleno, pasar el sitio a https cuando el certificado ya está (con copia y redirección), reparar archivos del núcleo modificados, activar la caché de página.
* "Pedírselo al hosting": para lo que depende del servidor (PHP viejo, servidor lento, SSL sin instalar, OPcache, caché de objetos, cron, conexiones a sí mismo, errores visibles, permisos) el plugin arma el mensaje para el soporte, con los datos técnicos y el nombre del hosting, listo para copiar. También aparece cuando un arreglo falla por permisos.
* "Deshacer todo lo de hoy": vuelve atrás todos los cambios de las últimas 24 horas.

= 1.9.1 =
* Avisos inmediatos de seguridad por correo (encendidos por defecto): administrador nuevo o usuario que pasa a administrador, plugin o tema instalado, plugin activado, tema cambiado, cambio del correo o de la dirección del sitio, registro abierto o rol por defecto cambiado, y código editado desde el panel. Dicen quién lo hizo y desde qué IP.
* Tarjeta "Vigilancia" en Protección: qué protecciones están activas y botón para activar cada una (Monitor de archivos, Vigilante semanal, avisos, listas negras, autorreparación).
* El Piloto ("Arreglar todo") propone encender el Monitor de archivos, el Vigilante semanal y los avisos.
* Arreglo: los indicadores de estado del panel se veían todos rojos desde la 1.5 (choque de estilos con el contador de la pestaña).

= 1.9.0 =
* Ocultar correos y teléfonos a los bots (nuevo interruptor): los correos, mailto:, tel: y enlaces de WhatsApp quedan cifrados en el código y un script chico los muestra a las personas. También se tapan los correos en las descripciones (meta, Open Graph y datos estructurados).
* Bloqueo por país de cualquier envío del sitio (no solo formularios conocidos), sin tocar el ingreso al panel ni los avisos de pagos. El país de Cloudflare solo se usa si el pedido viene de verdad desde Cloudflare.
* Listas negras públicas (Spamhaus DROP y StopForumSpam): esas redes no pueden entrar al sitio; se actualizan solas cada día.
* Botón "Es spam" en el Guardián de correos: bloquea para siempre esa IP y ese correo (lista "Marcados como spam", también admite @dominios).
* Resumen semanal por correo (los lunes) con lo frenado, los motivos, los países y los orígenes; botón para mandarlo en el momento.
* El Piloto propone activar las listas negras y ocultar los contactos.

= 1.8.0 =
* "Arreglar todo": el Piloto automático pasa a ser la primera pestaña y junta en una sola lista todo lo que el plugin sabe arreglar (también lo que propone la auditoría). Un botón aplica todos los arreglos sin riesgo y otro incluye los de riesgo medio; cada uno se revisa en la home y se deshace solo si rompe algo. Lo que se hace a mano viene con pasos numerados.
* Opcional: aplicar solos, cada noche, los arreglos sin riesgo (con correo de lo que se hizo).
* Antispam por país: aceptar formularios, comentarios, registros y correos solo desde los países elegidos (dato de Cloudflare o consulta gratuita guardada 7 días). El registro muestra el país de cada envío frenado.
* Encabezado "Update URI" (WordPress ya no lo confunde con otro plugin del directorio) y actualizaciones propias desde un update.json (Ajustes → Actualizaciones del plugin): todos los sitios se actualizan con el botón normal de WordPress.
* Las firmas del escáner de malware ya no están escritas enteras en el código, para que los antivirus (Wordfence, SiteGround Security) no las confundan con malware.
* Revisión con las reglas oficiales de Plugin Check (WordPress.org): sin errores.

= 1.7.0 =
* Guardián de correos (Protección): registra cada correo que envía el sitio con su origen (formulario, plugin, comentarios, registro, "olvidé mi contraseña"…), la dirección pedida y la IP, y muestra "¿De dónde salen los correos?".
* Retiene automáticamente el spam en el momento del envío, venga de donde venga: bots que no pasaron por la página, contenido de spam o IP reportada. Los retenidos quedan con "Enviar igual" y "Confiar en este origen". Los correos del sistema, de pedidos (WooCommerce) y los que dispara un editor nunca se retienen.
* "Puertas por donde entra spam": registro de usuarios abierto, comentarios abiertos que no se usan y antispam apagado, con un botón para cerrar cada una (deshacible). También las propone el Piloto automático.
* El antispam reconoce a las personas también por una cookie que se pone con la primera interacción, así funciona con formularios que envían por JSON.
* Aviso cuando el spam no sale del sitio (suplantación del dominio) con el paso a seguir (DMARC).

= 1.6.0 =
* Antispam (Protección → Antispam) sin captchas para las personas: ficha por JavaScript (los bots que envían directo al servidor quedan afuera), campo trampa invisible, tiempo mínimo para completar, límite de enlaces, enlaces en el nombre, palabras de spam editables, alfabetos ajenos al sitio, correos descartables, mensajes repetidos, límite de envíos por IP y consulta a StopForumSpam (IP y correo cifrado).
* Funciona con Contact Form 7 (y Ultra Addons), formularios de Elementor, WPForms, Fluent Forms, Gravity Forms, comentarios, registro de usuarios (también WooCommerce) y "olvidé mi contraseña".
* Modo "solo registrar" para probar sin frenar a nadie, registro con el motivo de cada envío y botón "No era spam", lista "Nunca bloquear". Tres envíos de spam en una hora bloquean la IP con el firewall.
* Opcional: Cloudflare Turnstile (verificación invisible y gratuita) en todos los formularios.
* El Piloto automático propone encender el antispam si hay formularios o comentarios sin protección.

= 1.5.0 =
* Piloto automático (pestaña nueva): todos los días y 10 minutos después de cada actualización revisa el sitio y deja una lista de propuestas con el arreglo listo. No aplica nada solo: cada propuesta tiene "Aprobar" e "Ignorar", y también "Aprobar todo".
* Revisa: Analytics/Tag Manager cargados dos veces, Site Kit duplicando, códigos que repiten lo que hace el plugin (schema, meta), ejemplos de WPCode con texto de plantilla, CSS que rompe menús, páginas de prueba/copias/gracias indexadas, imágenes sin texto alternativo, sitemap.xml viejo, direcciones de otro dominio o http, firewall apagado, encabezados de seguridad, plugins con vulnerabilidades que ya tienen actualización, base de datos para limpiar y optimizaciones sin riesgo apagadas. Lo que no se puede arreglar solo (H1, imágenes de relleno, video pesado, descripción) aparece con la indicación para hacerlo a mano.
* Al aprobar: revisa la home antes y después; si aparece un error, un Analytics/Tag Manager que deja de cargar, un recurso roto, CSS peligroso o texto de plantilla nuevo, deshace el cambio solo y te lo explica. Antes de reemplazar direcciones hace una copia de la base de datos.
* Aviso por correo cuando aparece algo nuevo (desactivable) y contador en la pestaña.

= 1.4.2 =
* Medición sin duplicados: si el Google Analytics de Medición ya está dentro del Tag Manager activo, no se vuelve a cargar (los contactos se siguen mandando por dataLayer/gtag). Se revisa sola cada día y al guardar.
* Detecta Tag Manager o Analytics cargados más de una vez (Código, tema, Elementor u otro plugin) y con "Dejar un solo cargador" apaga los códigos repetidos.
* Direcciones de otro dominio: busca imágenes, fuentes y CSS que se cargan desde un dominio de pruebas viejo o por http (Elementor, contenido y fuentes locales) y las reemplaza por la actual con un clic, regenerando el CSS. También en la auditoría.
* Reconoce la pantalla de verificación anti-bots del hosting (SiteGround "Un momento…", Cloudflare) en la auditoría, la revisión después de cada cambio y la autorreparación: no da falsas alarmas y explica qué pedirle al hosting.
* Nuevo interruptor: convertir en enlaces tel: los teléfonos escritos como texto (formato internacional y el de Datos de la empresa), para tocarlos en el celular y medirlos como contacto.

= 1.4.1 =
* Medición más fácil. Configuración automática: busca Google Analytics, Tag Manager y el píxel de Facebook ya instalados (en la página, la pestaña Código, el tema, Tag Manager y plugins como Site Kit, PixelYourSite, Facebook for WordPress, MonsterInsights o GTM4WP) y con "Sí, usar estos" los configura, activa las conversiones y apaga los códigos repetidos (deshacible).
* Pantalla simple: dos casilleros (Analytics y píxel) con "¿Dónde lo encuentro?" en 3 pasos y enlace directo; se puede pegar el código completo y el plugin saca el ID. Lo demás quedó en "Opciones avanzadas".
* Site Kit para ver las estadísticas: si Site Kit también pone el código, un botón lo apaga (Site Kit sigue mostrando los números).

= 1.4.0 =
* Nueva pestaña Medición (como Site Kit, sin instalar nada más).
* Google Analytics 4 y Tag Manager instalados una sola vez, con carga en la primera interacción para no frenar la página y sin medir a los administradores.
* Píxel de Meta con API de conversiones desde el servidor (token cifrado, deduplicación con event_id, fbp/fbc, botón de prueba y código de eventos de prueba).
* Conversiones automáticas: formularios enviados (Elementor, Contact Form 7, WPForms, Fluent, Gravity), clics en WhatsApp, teléfono y email → Analytics (generate_lead, click_whatsapp, click_phone, click_email), Meta (Lead, Contact) y dataLayer para Tag Manager.
* Estadísticas en el panel con una cuenta de servicio de Google: usuarios, visitas, páginas vistas, interacción y conversiones con comparación, gráfico diario, páginas más vistas, canales, contactos; Search Console con clics, impresiones, CTR, posición, búsquedas, páginas y oportunidades. Widget en el Escritorio.
* Avisos de medición duplicada (mismo ID en Código o dentro de Tag Manager, dos Analytics distintos).

= 1.3.2 =
* Revisión general. Seguridad: los 30 puntos de entrada AJAX y de formularios verifican permisos y nonce; las consultas SQL usan valores preparados; prueba de XSS con datos maliciosos en todos los registros (404, errores JS, firewall, actividad) sin hallazgos.
* SEO: las páginas internas ahora llevan schema WebPage y BreadcrumbList, y las entradas BlogPosting (autor, fechas, imagen, empresa). Entradas con article:published_time y modified_time.
* GEO: llms.txt ya no lista páginas marcadas "No indexar" desde el plugin ni páginas de gracias, pruebas, copias o de ejemplo. robots.txt por defecto suma Claude-SearchBot, Claude-User, Perplexity-User y Applebot-Extended.
* Velocidad: "ancho y alto de imágenes" ahora también cubre las imágenes del tema y de plugins (no solo las de la biblioteca).
* Desinstalación más completa.

= 1.3.1 =
* Autorreparación del diseño (nuevo interruptor y tarjeta en el Asistente): cada hora y 3 minutos después de cada actualización pide páginas como un visitante (con la caché incluida) y revisa que existan todos sus CSS y JS propios. Si la caché quedó pidiendo archivos borrados (CSS de Elementor regenerados, combinados de LiteSpeed), regenera los CSS de Elementor, vacía todas las cachés, vuelve a comprobar, lo registra con la causa probable (por ejemplo, qué actualización automática lo provocó) y avisa por email.
* Los archivos que faltan de verdad (fallan dos veces aun vaciando todo) dejan de disparar la limpieza y se muestran aparte.

= 1.3.0 =
* Nueva pestaña Protección.
* Firewall liviano: bloquea inyección SQL, XSS, lectura de archivos del servidor, ejecución de código, rutas de escáneres (.env, phpmyadmin, copias de wp-config) y herramientas de ataque (sqlmap, nikto, wpscan…). Modo "Solo registrar" para probar, prueba con un ataque de ejemplo, registro y bloqueo temporal de IPs que reinciden. Los editores con sesión no se revisan.
* Límite de pedidos por IP (ventana deslizante) y de páginas inexistentes por minuto, contra bots, scrapers y ataques chicos de denegación de servicio. IPs y direcciones permitidas.
* Encabezados de seguridad con un clic (nosniff, X-Frame-Options, Referrer-Policy, Permissions-Policy, CSP frame-ancestors, HSTS): en .htaccess o por PHP si el servidor no lo lee.
* Vulnerabilidades conocidas de WordPress, plugins y temas (base pública WPVulnerability), con qué versión las arregla; el vigilante semanal avisa las nuevas.
* Phishing: busca páginas falsas de login o tarjeta subidas al hosting (con cuarentena) y consulta si Google marcó el sitio como peligroso (Safe Browsing).
* Correo y dominio: revisa SPF, DKIM, DMARC, DNSSEC y CAA y da el registro exacto para copiar. Vigilancia del DNS con aviso si cambian la IP, el correo o los servidores de nombres.
* Copias de seguridad por lotes: base de datos diaria y completa semanal, rotación, descarga, envío de la base por email y guía para restaurar.
* Auditoría: nuevos chequeos de firewall, encabezados, vulnerabilidades y copias.

= 1.2.0 =
* Modo prueba (Optimizaciones): los interruptores que cambies se ven solo con tu sesión de administrador hasta tocar "Aplicar a todos". Indicador "Modo prueba" en la barra superior. Aplicar queda en el historial para deshacer.
* Revisión automática después de cada cambio: al volver al panel, el plugin pide la home como visitante y avisa si dejó de cargar Analytics o Tag Manager, si hay recursos nuevos que dan error, CSS que rompe menús, librerías repetidas, textos de plantilla o errores de PHP.
* Errores de JavaScript de los visitantes (nuevo interruptor): registra los errores reales de los navegadores (1 de cada 10 visitas, sin datos personales) con el plugin culpable, qué hacer y si empezó después de un cambio.
* Scripts externos pesados: analiza los scripts de otros sitios que cargan de entrada y pesan más de 50 KB, y los retrasa con un clic.
* Sitemaps duplicados: detecta un /sitemap.xml distinto del oficial (archivo físico o función PHP) y lo desactiva con un clic. También lo revisa el vigilante.
* PageSpeed con historial: "Medir ahora", gráfico de evolución y, con clave de API, medición semanal con aviso si baja 10 puntos o más junto con la lista de cambios del período.

= 1.1.0 =
* Nueva pestaña Asistente: arreglos con un clic para lo que más se repite en los sitios reales.
  * Códigos duplicados de schema y metaetiquetas: "Pasar datos y desactivar" copia teléfono, dirección, ubicación, redes, zonas, descripción y logo a Datos de la empresa (solo los campos vacíos; los logos rotos no se copian) y desactiva el código.
  * Analítica: lee el contenedor de Tag Manager y detecta GTM vacío, Analytics apagado o duplicado, o varios GTM. Opción "Analytics directo con retraso" con un clic, y botón "Retrasar" para cada código de seguimiento.
  * CSS que rompe menús y popups: botón "Corregir" que quita .elementor-widget, * o .e-con de la regla y guarda una revisión.
  * Páginas de gracias, copias y pruebas: "No indexar" y "Pasar a borrador" (queda la sugerencia de redirección).
  * Imágenes: completa los textos alternativos vacíos con el título o el nombre del archivo, y saltea los nombres sin sentido.
  * Textos de plantilla y relleno: dice en qué página y en qué elemento de Elementor están, con un enlace para abrirlo.
  * Buscador "¿De dónde sale esto?": busca cualquier texto o ID en la pestaña Código, el Tag Manager del plugin, Elementor (con el ID del elemento), el Código personalizado de Elementor, WPCode, el CSS adicional, las opciones del tema, los widgets, los archivos del tema y Funciones del sitio.
  * Vigilante semanal: corre la auditoría y manda un email solo si aparece algo nuevo (fallas nuevas, 404 frecuentes, problemas de medición). Tiene un botón "Probar ahora".
* Nuevo: "Agregar ancho y alto a las imágenes que no los tienen" (Optimizaciones → Imágenes), con las medidas reales del archivo. Reduce el CLS.
* Auditoría:
  * Recursos rotos (iframes, scripts, CSS, imágenes) con el ID del elemento de Elementor. Un iframe roto se marca como grave.
  * Videos pesados (más de 3 MB, sin portada o con autoplay).
  * Problemas de medición.
  * Ejemplo de WPCode visible ("Thank you for reading this post").
* La importación de WPCode ya no trae los ejemplos de fábrica.

= 1.0.5 =
* Nuevo: pestaña Redirecciones.
  * 301, 302 y 410, con comodín ("/blog/*" → "/novedades/*") y sin distinguir mayúsculas.
  * Conserva los parámetros utm y gclid, y bloquea los bucles.
  * Contador de usos.
  * Si cambia la dirección de una página publicada, la redirección se crea sola. Si una página se despublica o va a la papelera, aparece como sugerencia.
  * Registro de direcciones que dan 404 (sin escaneos de bots), con "Redirigir…" e "Ignorar".
  * Importa las redirecciones simples del plugin Redirection.
* /sitemap.xml y /sitemap_index.xml redirigen al sitemap real cuando no hay archivo ni plugin de SEO que los maneje.
* Auditoría:
  * "Textos de plantilla publicados" (Lorem ipsum, "Texto opcional en la cara frontal", "Título del Dorso", "Add Your Heading Text Here", "Haz clic en el botón Editar"…).
  * "CSS que rompe menús laterales, popups y barras fijas": transform, filter o will-change aplicados a .elementor-widget, .e-con o *.
  * "Librerías cargadas dos veces" (Lenis, GSAP, Swiper, jQuery, Font Awesome…).
* WebP: los PNG de pocos colores (logos e íconos) se prueban también en WebP sin pérdida, y se queda la versión más liviana. Para aplicarlo a lo ya convertido, tocá "Volver a revisar la biblioteca".
* WebP: las respuestas WebP llevan "Vary: Accept", para que funcione bien con CDN como Cloudflare. Las reglas se actualizan solas al actualizar el plugin.

= 1.0.4 =
* Nuevo: "Pasar todas las imágenes a WebP" (Optimizaciones → Imágenes). Convierte la biblioteca de a lotes cortos (retoma si se corta y saltea las imágenes que agotan la memoria). Crea "foto.jpg.webp" al lado de cada imagen y de todos sus tamaños, sin borrar ni cambiar los originales, y descarta la WebP si pesa más que el original.
* Entrega automática: en Apache y LiteSpeed con una regla en uploads/.htaccess, que también cubre los fondos de Elementor dentro de los CSS (Vary: Accept). Si el servidor no acepta la regla (Nginx), lo detecta solo con una prueba real y reescribe las imágenes en el HTML.
* Las imágenes nuevas se convierten al subirlas y sus copias se borran al borrar la imagen. "Pausar" vuelve a los originales sin borrar nada, y "Volver a los originales" borra las copias.
* Auditoría: avisa si la biblioteca no está en WebP y muestra el ahorro cuando sí.
* Corregido: un código nuevo de la pestaña Código podía desaparecer al guardarlo, si su identificador al azar salía con solo números (pasaba en 1 de cada 40 casos aproximadamente).

= 1.0.3 =
* Nuevo: avisos de duplicados SEO en Código. Detecta códigos que repiten el schema de empresa (también con "@type" en lista, como ProfessionalService + LocalBusiness) o los títulos y descripciones para Google y redes; los marca "Duplicado: desactivalo" y explica qué hacer.
* Nuevo en la auditoría: empresa repetida en el schema, etiquetas og:/description duplicadas, title que repite palabras, páginas que no deberían estar en Google (gracias, copias, pruebas) y páginas con títulos casi iguales.
* SEO propio: quita la repetición del title ("Marca | Servicio – Marca | Serv…") y en el inicio usa la descripción de la empresa en lugar de un recorte al azar del contenido.
* Nuevo en Peso: "Widgets de Elementor: qué addon usás de verdad". Revisa páginas, entradas y plantillas, y muestra por plugin qué widgets usás, cuántas veces y dónde; marca los addons sin uso o con pocos widgets y los widgets huérfanos.
* Nuevo: "Cargar los formularios solo donde se usan" (Contact Form 7 y complementos, incluido reCAPTCHA). Detecta formularios en el contenido, el pie, plantillas y popups.
* Nuevo: "Sitemap sin hoja de estilo (XSLT)" para quitar el aviso rojo de Chrome en wp-sitemap.xml.
* Nuevo: snippets PHP de WPCode. Indica cuáles ya hace Optimizador Pro y pasa el resto a un plugin propio "Funciones del sitio" (un archivo por snippet). Verifica la sintaxis antes, prueba cada código en un pedido aparte sin que el sitio lo ejecute y, si da error, vuelve atrás solo.
* La importación de WPCode funciona aunque WPCode esté desactivado.

= 1.0.2 =
* Nuevo: selección múltiple y acciones en lote en todos los listados con botones por fila (archivos desconocidos, hallazgos del escáner, cuarentena, tareas programadas, IPs bloqueadas, códigos). Casilla "Seleccionar todo", Shift+clic para rangos y un solo aviso de confirmación; se procesa de a uno con pausas para no saturar el hosting.
* Los registros de errores de PHP (error_log, debug.log) ya no se marcan como archivos sospechosos: van a su propia lista con el tamaño total y un botón "Borrar". Un error_log con código PHP adentro sigue tratándose como sospechoso.

= 1.0.1 =
* Nuevo: "Desactivar los comentarios en todo el sitio" (Optimizaciones → Limpieza). Reemplaza al plugin Disable Comments: cierra comentarios y pingbacks en todos los tipos de contenido, oculta los existentes, bloquea wp-comments-post.php, la API REST, XML-RPC y los feeds de comentarios, y quita el menú Comentarios, el widget y la barra de admin. No borra nada: al apagarlo todo vuelve.
* Aviso para migrar si el plugin Disable Comments sigue activo.

= 1.0.0 =
* Nuevo: Protección del ingreso (Seguridad → Protección del ingreso).
  * Límite de intentos por IP (por defecto 5 en 15 minutos → 30 minutos de bloqueo; 24 horas desde el tercer bloqueo), con lista blanca, desbloqueo manual y protección de XML-RPC. Mientras la IP está bloqueada no entra ni con la contraseña correcta.
  * Mensaje de error genérico (no revela si el usuario existe).
  * Verificación en dos pasos (TOTP) desde el perfil de cada usuario, con código QR, compatible con Google Authenticator, Authy y Microsoft Authenticator; 8 códigos de recuperación de un solo uso; protección contra reutilización de códigos; las cookies de sesión no se envían hasta validar el código; XML-RPC bloqueado para esas cuentas (las contraseñas de aplicación siguen funcionando). Un administrador puede desactivarla a otro usuario.
  * Aviso por email cuando un administrador ingresa desde una IP nueva.
  * Dirección de ingreso propia opcional: wp-login.php y wp-admin redirigen a "no encontrada" para quien no inició sesión; enlaces de ingreso, salida y contraseña olvidada usan la nueva dirección; se envía por email al guardarla.
  * Detección de IP detrás de Cloudflare o proxy.
  * Salida de emergencia: define( 'OPRO_DISABLE_LOGIN_PROTECTION', true ) en wp-config.php o renombrar la carpeta del plugin.
  * No duplica funciones si Wordfence, Limit Login Attempts, Solid Security, Two-Factor o WPS Hide Login ya las cubren.
* Nuevo: Registro de actividad: ingresos, intentos fallidos (agrupados), bloqueos, códigos incorrectos, IP nueva de administradores, usuarios creados, nuevos administradores, cambios de rol y de contraseña, plugins activados/desactivados/borrados y cambios de tema.
* Primeros pasos suma "Protegé el ingreso al panel".

= 0.9.0 =
* Nuevo: caché de páginas propia (pestaña Caché), para no instalar un plugin de caché.
  * Guarda una copia HTML de cada página para visitantes en wp-content/cache/opro/ y la entrega antes de cargar WordPress (advanced-cache.php + WP_CACHE, con verificación y vuelta atrás) o, si el hosting no lo permite, desde el plugin.
  * Nunca guarda: usuarios logueados, quien comentó, carrito/checkout/mi cuenta de WooCommerce, búsquedas, 404, páginas con contraseña, vistas previas, el panel, la API, direcciones con parámetros (salvo utm, fbclid, gclid…, que se ignoran), respuestas que crean cookies, ni las direcciones o cookies que excluyas.
  * Vaciado automático: al publicar o editar se vacían esa página, la home, el blog, sus categorías, etiquetas y autor; al cambiar el menú, los widgets, el tema, el Personalizador, plantillas de Elementor, plugins o los enlaces permanentes, toda la caché. Cada copia vence (10 horas por defecto) para que los formularios siempre tengan códigos válidos; una tarea horaria borra las vencidas.
  * Botón "Vaciar caché" en la barra superior. Cabecera X-OPRO-Cache: HIT/MISS y marca en el código fuente; la Auditoría la reconoce.
  * Gzip y caché del navegador en .htaccess (Apache/LiteSpeed), con verificación y reversión automática.
  * "Reemplazar WP Fastest Cache": lo desactiva (sin borrarlo), activa la caché propia y copia sus reglas de navegador, en un paso que se puede deshacer desde el historial.
  * No se activa si hay otro plugin de caché activo. Al desactivar Optimizador Pro se apaga la caché y se quitan advanced-cache.php y WP_CACHE; al desinstalar, también las copias.
* Primeros pasos y Auditoría recomiendan la caché propia cuando no hay otra (en servidores LiteSpeed, LiteSpeed Cache sigue siendo la primera opción).

= 0.8.2 =
* Rendimiento del propio plugin: las clases se cargan recién cuando se usan (autoload). En una visita al sitio se leen 6 archivos en lugar de 23: la carga del plugin baja de unos 13 ms a unos 3 ms sin OPcache, y la memoria de 2,5 MB a 0,9 MB. El monitor y la descarga de fuentes solo cargan su código cuando corre la tarea programada. Sin cambios de funciones.

= 0.8.1 =
* Nuevo: "CSS no crítico asíncrono" (Optimizaciones → Rendimiento). Las hojas que no hacen falta para ver la parte de arriba de la página (íconos, formularios, sliders, videos, fuentes, animaciones) se cargan sin bloquear, con respaldo para navegadores sin JavaScript. La lista se puede editar.
* Corregido: la Auditoría recomendaba opciones de LiteSpeed Cache en sitios que no lo usan. Ahora los consejos dependen del plugin de caché activo y, si no es LiteSpeed, apuntan a las opciones de Optimizador Pro (CSS asíncrono, diferir JS, retrasar terceros) o a WP Fastest Cache / WP-Optimize para la base de datos.

= 0.8.0 =
* Nuevo: "Alojar Google Fonts en el sitio". Descarga las Google Fonts que pida cualquier parte del sitio (tema, plugins o snippets) y las sirve desde el hosting con font-display: swap; quita los preconnect a Google.
* Nuevo: "Quitar fuentes de íconos sin uso". En cada página saca los packs de íconos que no aparecen (Font Awesome 4, Happy Addons/Hugeicons, Premium Addons, ElementsKit…).
* Lazy load: los videos propios que no se reproducen solos pasan a preload="none".
* Nuevo hallazgo y arreglo: fuentes locales de Elementor con la dirección vieja del sitio (errores 404 después de una migración). Elementor las vuelve a generar con la dirección actual.
* Nuevo hallazgo y arreglo: imágenes y videos que se cargan desde la dirección vieja del sitio, con reemplazo mediante la herramienta oficial de Elementor (solo si los archivos existen en el sitio).
* Imagen principal (LCP): la detección busca el fondo del primer bloque de Elementor (salteando el encabezado y descartando logos y el ícono del sitio), y un hallazgo avisa si se está precargando una imagen equivocada, con corrección en un clic.

= 0.7.0 =
* Corregido: el plugin pedía instalar LiteSpeed Cache aunque el sitio ya tuviera otro plugin de caché (por ejemplo WP Fastest Cache). Ahora reconoce 14 plugins de caché, solo recomienda LiteSpeed Cache en servidores LiteSpeed y, en Apache o Nginx sin caché, recomienda WP Fastest Cache.
* Corregido: después de cada cambio se vacía la caché de cualquier plugin conocido (WP Fastest Cache, W3 Total Cache, SiteGround, Breeze, Cache Enabler, además de LiteSpeed, WP Rocket y WP Super Cache); antes los cambios podían no verse con WP Fastest Cache.
* Nuevo: revisión de WP Fastest Cache (Auditoría, Primeros pasos y Arreglos automáticos): aplica en un clic los ajustes seguros (usuarios conectados, vaciar al publicar y actualizar, minimizar, no combinar CSS/JS, móvil) con deshacer, y señala los que van a mano (precarga, Gzip, caché del navegador).
* Nuevo, gratis (equivalentes a las funciones Premium): "Retrasar scripts de terceros" (chats, píxeles, Clarity, Hotjar, TikTok, LinkedIn… con la primera interacción, lista editable, ?opro_nodelay=1 para comparar), "Diferir JavaScript" con el sistema de WordPress 6.3+ (respeta dependencias, jQuery excluido) y "Lazy load de videos y mapas".

= 0.6.1 =
* Corregido: después de un intento de reinstalar WordPress, la verificación automática podía repetirse en cada carga del panel y provocar errores 504 en hosting lento. Ahora corre una sola vez y solo dentro del panel del plugin.
* Nuevo: "Reparar archivos" del núcleo. Descarga solo los archivos alterados o faltantes desde WordPress.org, los valida con la suma oficial y los reemplaza de a pocos (deshacible). La reinstalación completa queda como opción avanzada, con aviso para hosting compartido.
* Blindaje: la verificación usa pedidos livianos (un archivo estático y la home desde la caché) en lugar de forzar a WordPress a generar páginas; menos tiempo de espera. Evita el error 504.
* Escáner: el armado de la lista de archivos se corta a los 20 segundos (escaneo parcial avisado), lotes de 6 segundos con pausas, mensajes claros si no hay archivos o no se puede guardar, y aviso con el resultado al terminar.
* WP-Cron: botón "Eliminar" para tareas sospechosas o sin dueño (deshacible). Las tareas de WordPress quedan protegidas.
* Monitor de cambios mucho más liviano: solo lee el contenido de los archivos que cambiaron de tamaño o fecha.
* Integridad: reutiliza los md5 de archivos sin cambios (se relee todo cada 3 días).
* Auditoría: tiempo máximo de 40 s (antes 75 s, más que el corte de 60 s de muchos hostings). Pausas entre páginas en los análisis por lotes. Peso: hasta 6 páginas.
* Nuevo: Ajustes → Diagnóstico. Límites del servidor, prueba de velocidad del loopback y registro de cada tarea del plugin (duración, memoria y si el servidor la cortó).

= 0.6.0 =
* Nuevo: pestaña "Código", gestor de HTML, CSS y JavaScript que reemplaza a WPCode: header, inicio del body, footer, antes o después del contenido, o shortcode; condiciones por páginas (todas, inicio, páginas, entradas, elegidas o todas menos), dispositivo y usuarios; carga con retraso para píxeles y chats; prioridad; versiones anteriores; aviso de IDs de seguimiento duplicados (GA4, GTM, Ads, Meta Pixel, Clarity, schema). No ejecuta PHP. Requiere el permiso unfiltered_html.
* Nuevo: importador de WPCode. Copia los snippets compatibles como inactivos y después los reemplaza en un clic (activa los propios y desactiva los de WPCode, deshacible). Los snippets PHP se exportan listos para el functions.php del tema hijo.
* Nuevo: pestaña "Peso". Analiza el inicio y las páginas principales sin optimizaciones de LiteSpeed y muestra un ranking de plugins, tema, scripts externos y códigos propios por CSS, JS y código en línea, en qué páginas cargan, cuáles se cargan donde no se usan (formularios, sliders, feeds) y cuáles no cargan nada.
* Nuevo: SEO propio (Optimizaciones → SEO): title y meta description por página con descripción automática, canonical, noindex (también saca la página del sitemap) y Open Graph. Caja "SEO" en el editor; las sugerencias de Páginas se aplican ahí. Se apaga solo si hay un plugin de SEO.
* Primeros pasos suma el paso "Encontrá los plugins que más pesan" y hay recorridos para Código y Peso.

= 0.5.0 =
* Nuevo: pestaña "Primeros pasos", un asistente de 14 pasos en orden (backup, análisis, PageSpeed inicial, revisión de seguridad, caché, Elementor/Astra, arreglos rápidos, SEO crítico, páginas, analítica, GEO, blindaje, monitor y verificación final). Cada paso se marca solo cuando el plugin detecta el cambio, tiene botones para ejecutarlo ahí mismo y se puede saltear o retomar. Guarda el puntaje inicial de PageSpeed y muestra el antes y después.
* Nuevo: "Aplicar arreglos rápidos" activa en un clic todas las optimizaciones de riesgo bajo que detectó el análisis (cada una queda en el historial para deshacerla por separado).
* Nuevo: recorridos guiados con ventanas emergentes en cada pestaña (Siguiente, Anterior, Cerrar, teclado y lector de pantalla). Se muestran solos la primera vez y se pueden repetir con el botón "Ver recorrido".
* Al activar el plugin se abre Primeros pasos. La Auditoría muestra un aviso con el siguiente paso pendiente.

= 0.4.1 =
* Nuevo: botón "Reinstalar WordPress" en Seguridad → Integridad. Usa el proceso oficial de WordPress (update-core.php, do-core-reinstall), no toca base de datos, wp-content, wp-config.php ni .htaccess, y al terminar verifica la integridad automáticamente con un aviso del resultado (también tras cualquier actualización del núcleo).

= 0.4.0 =
* Nuevo módulo Seguridad: verificación de integridad del núcleo y de los plugins de WordPress.org, detección de carpetas y archivos desconocidos en la raíz, escáner de código malicioso por lotes (incluye opcionalmente los otros sitios de la cuenta), revisión de base de datos, administradores y WP-Cron, cuarentena reversible, blindaje por .htaccess con verificación y reversión automática, y monitor de cambios con alertas por email.
* La seguridad se integra en la auditoría y el plan de acción.

= 0.3.0 =
* Nuevo: pestaña "Arreglos automáticos": aplica con un clic la configuración recomendada de LiteSpeed Cache (vía su API), Elementor y Astra, y permite activar/desactivar snippets de seguimiento o schema duplicados (WPCode y Código personalizado de Elementor).
* Nuevo: aplicar los titles y meta descriptions sugeridos directamente en Rank Math, Yoast SEO o SEOPress (uno por uno, editables, o en lote para las páginas sin description).
* Nuevo: historial de cambios con botón "Deshacer" para cada cambio automático (también para los botones "Arreglar").
* Botones "Aplicar automáticamente" en la auditoría y en el plan de acción.

= 0.2.0 =
* Nuevo: pestaña "Plan de acción" con el paso a paso por etapas, casillas que se guardan, progreso y tareas resueltas marcadas automáticamente al volver a analizar.
* Nuevo: pestaña "Páginas": analiza la home, las páginas y las entradas recientes (title, meta description, H1, noindex, imágenes, velocidad) y sugiere title y meta description para cada una.
* Plan exportable en Markdown.

= 0.1.0 =
* Primera versión.
