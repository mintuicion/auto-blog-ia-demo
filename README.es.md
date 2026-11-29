🇬🇧 [Read in English](README.md)

# Auto Blog IA (Demo)

**Plugin de WordPress que genera entradas de blog con IA (Google Gemini) como bloques nativos de Gutenberg, a partir de una cola de temas y en segundo plano.**

`PHP` · `WordPress` · `Gutenberg` · `WP-Cron` · `Gemini API`

> Versión de demostración reducida de un plugin propio, publicada como portafolio.
> Todos los derechos reservados: consulta [LICENSE](LICENSE). *Reduced demo of a proprietary plugin, published for evaluation only.*

<!-- Añade aquí una captura o un GIF, por ejemplo: ![Ajustes](docs/ajustes.png) -->

## Qué hace

1. Toma el primer tema de una **cola editable** (`Tema | palabra clave`).
2. Pide a **Google Gemini** un artículo estructurado como JSON, validado con un esquema.
3. Lo convierte a bloques de Gutenberg (títulos, párrafos con negrita/cursiva y listas).
4. Crea la entrada como borrador o pendiente de revisión y lo anota en un **registro**.

Se puede ejecutar a mano o programar con WP-Cron (una vez, cada hora o a diario). Procesa **un tema por ejecución** para no sobrecargar el servidor.

## Qué puedes revisar aquí

- **Arquitectura:** PHP orientado a objetos, clase `final` con patrón *singleton*, constantes para claves de opciones y *hooks*, y separación clara entre panel, cola, cliente de IA y generación de bloques.
- **Seguridad:** comprobación de capacidades (`manage_options`), *nonces* en cada acción, saneado de entradas (`sanitize_*`, `wp_unslash`) y escapado de salidas (`esc_*`, `wp_kses`).
- **Gestión de la clave de API:** puede definirse en `wp-config.php` (`ABIAD_GEMINI_KEY`) con prioridad sobre la base de datos; el campo se muestra enmascarado y nunca se vuelve a imprimir.
- **Robustez:** reintentos con *backoff* ante 429/5xx, reintento sin esquema si el modelo lo rechaza, extracción tolerante del JSON de la respuesta y bloqueo contra ejecuciones solapadas.
- **Integración con WordPress:** `admin_post_*`, WP-Cron (eventos únicos y periódicos), *transients*, Options API, *redirects* seguros y limpieza al desactivar y desinstalar.
- **Internacionalización:** todos los textos de la interfaz pasan por la API i18n de WordPress con *text domain*, plantilla `.pot` y traducción al español incluida; el idioma de los artículos generados se toma por defecto del idioma del sitio.
- **Convivencia:** prefijos propios (`ABIAD`, `abiad_*`) para coexistir con la versión completa en el mismo sitio.

## Límites de la demo

- Un único proveedor de IA (Google Gemini).
- Máximo **5 temas** en la cola y **10 entradas** generadas en total.
- Siempre como borrador o pendiente: no publica automáticamente.

## La versión completa (privada)

La versión completa es un producto distinto y no forma parte de este repositorio. Incluye:

- Más proveedores de texto: OpenAI, Claude y APIs compatibles.
- Imágenes destacadas con control de calidad por visión y compresión AVIF.
- Enlaces internos automáticos (productos, categorías, páginas).
- Multiidioma con Polylang y WPML.
- SEO (Yoast, Rank Math, SEOPress) y redes sociales.
- Reanudación automática, regeneración de imágenes y guía de uso integrada.

Si te interesa, puedo enseñarte una demo o hablar de una licencia comercial.

## Instalación (solo para evaluar)

En un WordPress **local o de pruebas**: *Plugins → Añadir nuevo → Subir plugin* con el zip de la carpeta `auto-blog-ia-demo/`, activar, y en *Auto Blog IA Demo → Ajustes* pegar una clave de Gemini (gratuita en [aistudio.google.com/apikey](https://aistudio.google.com/apikey)).

La interfaz del panel es traducible: está escrita en inglés y sigue el idioma de tu WordPress. Incluye traducción al español (cualquier idioma `es_*` la usa).

## Estructura

```
auto-blog-ia-demo/
├── auto-blog-ia-demo.php
└── languages/
    ├── auto-blog-ia-demo.pot          # plantilla para nuevas traducciones
    ├── auto-blog-ia-demo-es_ES.po     # traducción al español (fuente)
    └── auto-blog-ia-demo-es_ES.mo     # traducción al español (compilada)
```

## Licencia y uso comercial

Todos los derechos reservados. Consulta el archivo [LICENSE](LICENSE).
Para usar el plugin en un sitio web o adquirir una licencia comercial,
contáctame en **[mintuicion.com](https://mintuicion.com)**.
El uso sin autorización puede dar lugar a reclamaciones, incluida la
solicitud de retirada (DMCA) a hostings y plataformas.

## Autor

**Juan Jiménez-Castellanos-Carmona** (Mintuicion) · [mintuicion.com](https://mintuicion.com)
