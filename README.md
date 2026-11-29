🇪🇸 [Leer en español](README.es.md)

# Auto Blog IA (Demo)

**A WordPress plugin that generates blog posts with AI (Google Gemini) as native Gutenberg blocks, from a topic queue, running in the background.**

`PHP` · `WordPress` · `Gutenberg` · `WP-Cron` · `Gemini API`

> Reduced demo of a proprietary plugin, published as a portfolio piece.
> All rights reserved: see [LICENSE](LICENSE). *Versión de demostración de un plugin propio, publicada como portafolio.*

<!-- Add a screenshot or GIF here, for example: ![Settings](docs/settings.png) -->

## What it does

1. Takes the first topic from an **editable queue** (`Topic | keyword`).
2. Asks **Google Gemini** for an article structured as JSON, validated against a schema.
3. Converts it to Gutenberg blocks (headings, paragraphs with bold/italic, and lists).
4. Creates the post as a draft or pending review and records it in an **activity log**.

It can be run manually or scheduled with WP-Cron (once, hourly or daily). It processes **one topic per run** so it never overloads the server.

## What you can review here

- **Architecture:** object-oriented PHP, a `final` class using the singleton pattern, constants for option keys and hooks, and a clear split between admin panel, queue, AI client and block generation.
- **Security:** capability checks (`manage_options`), nonces on every action, input sanitization (`sanitize_*`, `wp_unslash`) and output escaping (`esc_*`, `wp_kses`).
- **API key handling:** it can be defined in `wp-config.php` (`ABIAD_GEMINI_KEY`) and takes priority over the database; the field is masked and the key is never printed back.
- **Robustness:** retries with backoff on 429/5xx, a fallback request without schema if the model rejects it, tolerant extraction of JSON from the response, and a lock against overlapping runs.
- **WordPress integration:** `admin_post_*`, WP-Cron (single and recurring events), transients, the Options API, safe redirects, and cleanup on deactivation and uninstall.
- **Internationalization:** every user-facing string goes through the WordPress i18n API with a text domain, a `.pot` template and a bundled Spanish translation; the language of the generated articles defaults to the site language.
- **Coexistence:** its own prefixes (`ABIAD`, `abiad_*`) so it can live alongside the full version on the same site.

## Demo limits

- A single AI provider (Google Gemini).
- At most **5 topics** in the queue and **10 generated posts** in total.
- Always saved as draft or pending: it never publishes automatically.

## The full version (private)

The full version is a separate product and is not part of this repository. It includes:

- More text providers: OpenAI, Claude and OpenAI-compatible APIs.
- Featured images with vision-based quality control and AVIF compression.
- Automatic internal linking (products, categories, pages).
- Multilingual support with Polylang and WPML.
- SEO (Yoast, Rank Math, SEOPress) and social metadata.
- Automatic resume, image regeneration and a built-in usage guide.

If you are interested, I would be happy to show you a demo or discuss a commercial license.

## Installation (for evaluation only)

On a **local or staging** WordPress site: *Plugins → Add New → Upload Plugin* with the zip of the `auto-blog-ia-demo/` folder, activate it, and in *Auto Blog IA Demo → Ajustes* (Settings) paste a Gemini API key (free at [aistudio.google.com/apikey](https://aistudio.google.com/apikey)).

The admin interface is translatable: it is written in English and follows your WordPress language. A Spanish translation is included (any `es_*` locale uses it).

## Structure

```
auto-blog-ia-demo/
├── auto-blog-ia-demo.php
└── languages/
    ├── auto-blog-ia-demo.pot          # template for new translations
    ├── auto-blog-ia-demo-es_ES.po     # Spanish source
    └── auto-blog-ia-demo-es_ES.mo     # Spanish compiled
```

## License and commercial use

All rights reserved. See the [LICENSE](LICENSE) file.
To use the plugin on a website or to acquire a commercial license,
contact me at **[mintuicion.com](https://mintuicion.com)**.
Unauthorized use may lead to claims, including takedown requests (DMCA)
sent to hosting providers and platforms.

## Author

**Juan Jiménez-Castellanos-Carmona** (Mintuicion) · [mintuicion.com](https://mintuicion.com)
