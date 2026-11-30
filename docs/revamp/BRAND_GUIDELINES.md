# eLive brand and design foundation
Verified sources: resources/css/app.css, resources/css/filament/admin/theme.css, app/Providers/Filament/AdminPanelProvider.php.
- Brand: eLive; product: eLive Events. Preserve casing and existing public/eLive-Logo.png. No emojis in UI.
- Primary navy #161943; secondary blue #007AB2; accent orange #FF9800.
- Public supporting defaults: background #F7F8FC, surface #FFFFFF, text #161943, muted #667085, border #E6E8EF. Admin supporting colors currently differ; standardize only after visual and accessibility review.
## Architecture proposal
`config/brand.php` defines the current platform defaults. Filament reads its identity, font and brand palette from this file. Active public pages, the scanner header, browser error pages and branded emails read the logo path from the same configuration. The shared mail header builds its absolute URL from `app.url` so it works for queued mail. Archived ticket terms retain their original markup.

The Filament panel and public pages using `resources/css/app.css` now emit the configured primary, secondary and accent colors as CSS variables. Both compiled themes retain the approved fallback values. The shared stylesheets use those variables for brand colors while keeping existing semantic colors and theme-specific shades. Standalone page styles, email and PDF palettes remain separate.

Preserve native Filament components, existing contrast and surface styles, historical issued documents and templates, and scoped organization/event branding. Database-backed settings, preview, versioning, rollback and cache invalidation require further design work.
## Acceptance
No uncontrolled hardcoded brand values in new UI; preserve brand and status semantics, accessible contrast, mobile and dark mode. Ordinary published color/logo changes should propagate to connected surfaces without editing individual pages; structural redesign still requires development.
