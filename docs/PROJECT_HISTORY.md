# Project history — Mamoni Bosraloy (Fashion-Ecommerce)

Chronological record so a new Claude session (any account) can continue without redoing work. Pair with `CLAUDE.md`
(rules/checklist) and `docs/feature-status.md` (feature/evidence table). Dates are commit dates.

## Sessions reviewed

Claude account session list (checked 2026-12-22): the account holds many sessions for **other** repositories
(MoslaMart, HR ERP/PRA, portfolio, matrimony, etc.). They are unrelated and were not mixed into this history.

| Session | Dates | Repo relevance |
| --- | --- | --- |
| `session_01VhR2E9MayFR8MNZfNSMZdF` "Mamoni Bosraloy ই-কমার্স প্রকল্প" | 2026-11-23 → 2026-12-22 | **The only session for this repo.** Everything from the rebrand onward (commits `e39316b` … `ae15061`+). Dev branch `claude/magical-hawking-gigs0g`, kept in sync with `main`. |
| (earlier work, 2026-10-11 → 10-15) | commits `76b63a6` … `33beb5d` | Original Laravel/Filament/Livewire storefront + CMS (generic "fashion" store, `AGENTS.md`/Boost rules). Not part of the session list above (made before; tool unknown). Treat as the baseline. |

## Timeline

### Baseline (Oct 2026)
- `76b63a6`…`33beb5d`: generic fashion store: Laravel + Filament admin (`CommerceResource` pattern), Livewire cart/product
  purchase, PostgreSQL/Redis CI, English/Bangla locale, BDT, COD checkout, coupons, shipping zones, returns, reports,
  SEO (sitemap, JSON-LD), CSV import/export, scoped roles, isolated Playwright browser review. Docs: `architecture.md`,
  `feature-status.md`, `deployment.md`.

### 2026-11-23 — Rebrand + Bangladesh phases 1–6 (user asked "continue phase 1-3", "phase 4", "5", "6")
- `e39316b` Rebrand to **Mamoni Bosraloy**, shapla logo, 26-product BD demo catalog, redesigned storefront.
- `01f82d7` Phone-first BD checkout: 64-district dropdown, auto shipping zone, optional email (placeholder
  `phone-…@phone.invalid`), free-delivery threshold.
- `fb85e57` Search aliases/filters, reviews (moderated), order tracking, asset caching.
- `cf39480` Manual bKash/Nagad send-money payments (+ admin verify) and optional Pixel/GA.
- `062daf3` WebP responsive images, independent admin language, sales dashboard.

### 2026-11-28 — Deployment + UI iterations (driven by the owner's screenshots)
- Environment: owner's Windows PC had PHP 8.2 (project needs 8.4) → decided to **skip local PHP and deploy straight to
  the VPS via Docker**.
- `159a8fd`/`6871817` PHP image gets GD (jpeg/webp); `media.variants` → `jsonb`; review POST bug for signed-in users.
- `1168520`, `6d33cfa`, `9a57e6b` VPS deployment: `compose.vps.yaml` (project `mamoni`, `127.0.0.1:8090`, memory caps),
  `deploy/deploy.sh`, `docs/deployment.md`, self-hosted-runner workflow, Cloudflare Tunnel `mamoni.shafiqul.dev`.
  Fixed on VPS: Postgres password mismatch (recreate only `mamoni_postgres-data`), tunnel type must be HTTP.
- `d225fcc`, `a09dfbf`, `d0bed50`: refreshed storefront, admin dashboard, home polish (sticky header, hero autoplay,
  tiles, how-to-order).
- `d63896c`, `25f8d70`: logo sub-line from settings; Settings form accepts all keys (`SettingResource::KEYS`).
- `def1e98`, `077151b`: new footer + developer credit (shafiqul.dev); mobile fixes.
- `18c09c0`: mobile hero/product-card/palette/footer overflow fixes.
- `25f71ed`: admin prices/coupons/delivery charges entered in **taka** (Money::toTaka/fromTaka).
- CI repeatedly fixed along the way (jsonb DISTINCT, hero slides, district select, srcset checks).

### 2026-11-30 — Product page + product upload UX
- `7d5d0eb`…`f924ece`: product page rebuilt: colour swatches/size chips/qty stepper → Daraz-style thumbnail gallery,
  image colour chips, size boxes, Buy now + Add to bag, `−%` pill, Bangla colour/size labels; CSS for full uncropped photos.
  Browser tests updated (`.opt-color`/`.opt-size` clicks, `input[name=email]`, `#gallery-main`).
- `fdf559f`, `4fd84b9`: admin **Quick add product** (details, photos, taka price, colours × sizes, opening stock),
  navigation order (Products first).
- `38f1899`: **Delete product** action (`ProductDeleteService`; products with orders must be archived) and slug
  auto-generated from the name.
- `7eac760`: comma-separated colours/sizes split; **Add colours / sizes** row action; photo no-crop CSS.
- `ae15061`: **SKU auto-generation** (`App\Support\Sku`, editable in Variants; used by quick add/add options).
- Follow-up (this commit): fixed a real bug — `Variant` guards `stock`, so quick add created variants with stock 0;
  now `forceFill`; repair migration `2026_11_30_000001_repair_quick_add_opening_stock.php` restores stock for variants
  that have an "Opening stock" movement but stock 0 and no orders. CI on `ae15061` was red only because of this.

### 2026-12-22 — Transfer preparation
- Owner wants to move the project to another Claude account → created `CLAUDE.md` and this file.

## Decisions & owner preferences (settled — do not re-ask)

- Brand name in English settings `brand_name` and Bangla `brand_name_bn`; big Bangla logo text uses the Bangla name.
- Storefront default language Bangla (`STORE_DEFAULT_LOCALE=bn`); admin default English with a bn switch.
- Online payments stay disabled until real provider credentials exist; manual bKash/Nagad send-money is the substitute.
- Prices in taka in admin; paisa in DB. Whole-taka rounding accepted.
- Product visibility: published + ≥1 variant. Stock only via "Adjust stock" (and opening stock at creation).
- Products can't be hard-deleted if ordered → archive. Test products may be deleted.
- Deployment: Docker on shared VPS, Cloudflare Tunnel, auto-deploy on push to `main` via self-hosted runner (to be set up).
- Owner wants Daraz/WooCommerce-style simplicity for product upload and product pages.

## Errors seen & fixes (short)

| Symptom | Cause | Fix |
| --- | --- | --- |
| Local `php artisan` fails | PHP 8.2 vs required ≥ 8.4.1 | Use Docker/CI instead |
| Deploy: Postgres auth failed | `.env` placeholder password | New hex password, drop only `mamoni_postgres-data` |
| Tunnel "first record does not look like a TLS handshake" | Cloudflare route type HTTPS | `http://127.0.0.1:8090` |
| Settings "selected setting is invalid" | key missing in `SettingResource::KEYS` | add key |
| Admin form price in poisha confusion | raw paisa inputs | taka inputs |
| Product invisible | no variant yet | add variant (now automatic in Quick add) |
| Colours `Red,Purple,Mustard` as one colour | tag input not split | split on comma (client + server) |
| Photo cropped on product page | `object-fit:cover` 3:4 | `contain`, natural ratio |
| Quick-add products "Sold out" | `Variant::$guarded` ignored `stock` | `forceFill` + repair migration |
| CI browser red after footer | footer `aria-label="Email"` link | locate `input[name=email]` |
| Wrong deploy command pasted | two commands glued (`deploy.shcd`) | give a single line |

## Still not done / depends on the owner

See "Open items" in `CLAUDE.md`. Notably: runner install, payment/courier/SMS credentials, real catalog photos,
production env hardening, backups.
