# Changelog

All notable changes to this project will be documented in this file.

## Unreleased

Fixed: links and rewrite rules disagreed on the main site. The module loads on `init`, after WordPress has built `$wp_rewrite` with the stored structure. Rewrite rules therefore kept `/blog` while `get_permalink()` left it out, so post links led to a 404. The module now re-initialises `$wp_rewrite` with the cleaned structure and keeps the extra rules, non-WP rules and endpoints other plugins registered before. After updating, flush the rewrite rules of the main site once.
