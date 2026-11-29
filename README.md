# Auto Blog IA (Demo)

> **Proyecto de portafolio / Portfolio project.**
> Este repositorio es una **versión de demostración reducida** de un plugin
> propio. Se publica únicamente para que se pueda evaluar mi trabajo.
> **No está licenciado para uso en producción, modificación ni redistribución,
> ni personal ni comercial, sin mi permiso previo por escrito.**
> *This repository is a reduced demo of a proprietary plugin, published for
> evaluation only. It is not licensed for production use, modification or
> redistribution without prior written permission.*

Plugin de WordPress que escribe entradas de blog con IA a partir de una cola de temas y las deja como borrador en **bloques nativos de Gutenberg**. Trabaja en segundo plano y procesa **un tema por ejecución**.

Versión demo 0.1.0 · WordPress 6.5+ · PHP 7.4+

## Qué hace esta demo

1. Toma el primer tema de una **cola editable** (`Tema | palabra clave`).
2. Pide a **Google Gemini** un artículo estructurado como JSON, validado con un esquema.
3. Lo convierte a bloques de Gutenberg (títulos, párrafos con negrita/cursiva y listas).
4. Crea la entrada como borrador o pendiente de revisión, y lo anota en un **registro**.

Se puede ejecutar a mano o programar con WP-Cron (una vez, cada hora o a diario).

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

## Enfoque técnico (lo que sí puedes revisar aquí)

- PHP orientado a objetos: clase `final` con patrón *singleton* y constantes para claves de opciones y *hooks*.
- Integración con la API de WordPress: `admin_post_*`, WP-Cron (eventos únicos y periódicos), *transients* como bloqueo, Options API y *redirects* seguros.
- **Seguridad**: comprobación de capacidades (`manage_options`), *nonces* en cada acción, saneado de entradas (`sanitize_*`, `wp_unslash`) y escapado de salidas (`esc_*`, `wp_kses`).
- **Gestión de la clave**: puede definirse en `wp-config.php` (`ABIAD_GEMINI_KEY`) con prioridad sobre la base de datos; el campo se muestra enmascarado y nunca se vuelve a imprimir.
- **Robustez**: reintentos con *backoff* ante 429/5xx, reintento sin esquema si el modelo lo rechaza, extracción tolerante del JSON de la respuesta y bloqueo contra ejecuciones solapadas.
- Limpieza al desactivar y al desinstalar el plugin.
- Prefijos distintos (`ABIAD`, `abiad_*`) para convivir con la versión completa en el mismo sitio.

## Instalación (solo para evaluar)

En un WordPress **local o de pruebas**: *Plugins → Añadir nuevo → Subir plugin* con el zip de la carpeta `auto-blog-ia-demo/`, activar, y en *Auto Blog IA Demo → Ajustes* pegar una clave de Gemini (gratuita en [aistudio.google.com/apikey](https://aistudio.google.com/apikey)).

## Estructura

```
auto-blog-ia-demo/
└── auto-blog-ia-demo.php
```

## Licencia y uso comercial

Todos los derechos reservados. Consulta el archivo [LICENSE](LICENSE).
Para usar el plugin en un sitio web o adquirir una licencia comercial,
contáctame en **[mintuicion.com](https://mintuicion.com)**.

## Autor

**Juan Jiménez-Castellanos-Carmona** (Mintuicion) · [mintuicion.com](https://mintuicion.com)
