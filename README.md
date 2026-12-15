# TableX (جدولینو) — جدول‌های حرفه‌ای برای وردپرس

نسخه 0.1.0 — **فاز ۱**: هسته MVC + انتقال کامل، اعتبارسنجی‌شده و قابل‌ازسرگیری جدول‌های TablePress.

## ۱. ساختار واقعی TablePress (اثبات‌شده از سورس رسمی)

منبع: سورس رسمی TablePress در GitHub (`models/model-table.php`، `models/model-post.php`، `classes/class-tablepress.php`)، نسخه **3.5.1** (`TablePress::version`)، `table_scheme_version = 3`، `db_version = 140`.

| داده | محل ذخیره |
|---|---|
| نگاشت Table ID → Post ID | گزینه `tablepress_tables` به‌صورت JSON: `{"last_id":N,"table_post":{"1":123}}`. شناسه‌ها رشته‌اند (`[A-Za-z0-9_-]`) |
| نوع پست | `tablepress_table` (فیلتر `tablepress_post_type`) |
| نام / توضیح | `post_title` / `post_excerpt` |
| محتوای سلول‌ها | `post_content` = آرایه دوبعدی JSON از رشته‌ها (`post_mime_type = application/json`) |
| نویسنده / آخرین تغییر | `post_author` / `post_modified` |
| تنظیمات جدول | post meta `_tablepress_table_options` (JSON) |
| نمایش ردیف/ستون | post meta `_tablepress_table_visibility` (JSON: `{"rows":[1,0,…],"columns":[…]}`) |

تفاوت نسخه‌ها:
- در 1.x و 2.x مقدار `table_head` و `table_foot` بولین بود. در 3.x این دو عدد صحیح‌اند (تعداد ردیف‌های هدر و فوتر). مپر هر دو حالت را پشتیبانی می‌کند.
- در 3.0 دستورهای سفارشی DataTables به نسخه 2 تبدیل شدند. این دستورها بدون تغییر نگه داشته می‌شوند.

رویدادهای رسمی که استفاده شده‌اند: `tablepress_event_saved_table`، `tablepress_event_deleted_table` و `tablepress_event_changed_table_id`.

**روش خواندن:** اگر TablePress فعال باشد، داده با API رسمی خوانده می‌شود (`TablePress::$model_table->load( $id, true, true )`). اگر غیرفعال باشد، یک آداپتر فقط‌خواندنی همان داده‌ها را با `get_option`، `get_post` و `get_post_meta` می‌خواند. یعنی مهاجرت بعد از غیرفعال کردن TablePress هم ممکن است. **هیچ کدی در TableX روی داده‌های TablePress نمی‌نویسد.**

**موارد تأییدنشده:**
- نشانگرهای سلول ادغام‌شده (`#colspan#`، `#rowspan#`، `#span#`) و فرمول‌ها (`=…`) در فایل‌های بررسی‌شده نبودند. این نشانگرها و فرمول‌ها بدون تغییر و بایت‌به‌بایت منتقل می‌شوند. رندرکننده هم نشانگرهای ادغام را تفسیر می‌کند، ولی **فرمول‌ها هنوز محاسبه نمی‌شوند**.
- کلید نسخه در `tablepress_plugin_options` برای حالتی که افزونه غیرفعال است حدس است. اگر پیدا نشود، نسخه `unknown` گزارش می‌شود.

## ۲. معماری

```
tablex.php                 bootstrap + PSR-4 autoload (Composer اختیاری)
app/Core/                  Plugin (composition root)، ServiceContainer، Loader، View، Activator، Deactivator
app/Database/              Schema (dbDelta, InnoDB)، Transaction
app/Models/                Table، TableRow، TableSetting، TableSource، ImportJob، TableRevision، SyncLog، DesignPreset
app/Sources/               SourceAdapterInterface، SourceRegistry، SourceTable (DTO)
app/Sources/TablePress/    TablePressAdapter (read-only)، OptionsMapper
app/Services/Import/       ImportManager، Validator، CanonicalSerializer
app/Services/Sync/         SyncManager (manual/auto + conflict)
app/Services/Render/       TableRenderer
app/Controllers/           Admin، Api (REST)، Frontend (shortcode)، SyncHooks
app/Views/                 admin/*، frontend/table
assets/                    admin.js (vanilla)، css
```

### جداول دیتابیس
- `tablex_tables`: متادیتای جدول. وضعیت‌ها: `staging`، `published`، `quarantine`، `draft`.
- `tablex_rows`: هر ردیف یک رکورد، با کلید یکتای `(table_id,row_index)`. سلول‌ها به‌صورت JSON با Unicode اسکیپ‌شده ذخیره می‌شوند، پس فارسی و ایموجی حتی روی دیتابیس utf8 قدیمی هم سالم می‌مانند.
- `tablex_table_settings`: سه scope جدا دارد:
  - `content`: از منبع می‌آید.
  - `source`: داده خام منبع، بدون تغییر.
  - `design`: مخصوص TableX است و **هیچ‌وقت در Sync بازنویسی نمی‌شود**.
- `tablex_sources`: کلید یکتای `(source_type, source_id)` جلوی انتقال تکراری را در سطح دیتابیس می‌گیرد.
- `tablex_import_jobs`، `tablex_revisions`، `tablex_sync_log`، `tablex_design_presets`.

## ۳. چرخه انتقال

`init → rows → settings → validate → finalize`

1. **init:** منبع خوانده و اثرانگشت‌گیری می‌شود و یک جدول مخفی `staging` ساخته می‌شود.
2. **rows:** ردیف‌ها به‌صورت Batch کپی می‌شوند (پیش‌فرض ۲۰۰ ردیف، فیلتر `tablex_import_batch_size`). هر Batch یک Transaction است و upsert ایدمپوتنت دارد، پس ادامه دادن کار نیمه‌تمام امن است.
3. **settings:** تنظیمات map‌شده و داده خام منبع ذخیره می‌شوند.
4. **validate:** این موارد مقایسه می‌شوند:
   - تعداد ردیف، ستون و سلول
   - ترتیب و پیوستگی ردیف‌ها
   - تک‌تک سلول‌ها با `===`
   - Checksum از نوع SHA-256 روی Canonical Serialization
   - عنوان و توضیح
   - تنظیمات خام و map‌شده
   - Visibility
   - آمار لینک، تصویر، HTML، سلول خالی، چندخطی، غیرASCII، ایموجی، ادغام و فرمول در هر دو طرف
5. **finalize:** فقط با نتیجه `verified` یا `warning` انجام می‌شود و داخل یک Transaction است:
   - در Import، وضعیت جدول به `published` تغییر می‌کند.
   - در Sync، ابتدا یک Revision از محتوای فعلی گرفته می‌شود. بعد ردیف‌ها و scopeهای content و source جایگزین می‌شوند و scope `design` دست نمی‌خورد.

نتیجه یکی از این‌هاست: `verified`، `warning`، `partial` یا `failed`. **نتیجه partial هرگز منتشر نمی‌شود** و نسخه staging قرنطینه می‌شود.

اگر منبع وسط کار تغییر کند، Job از اول شروع می‌شود (حداکثر ۳ بار). Job قفل ردیفی اتمیک دارد، پس دو درخواست هم‌زمان یک Job را پردازش نمی‌کنند. لغو، تلاش مجدد و ادامه کار نیمه‌تمام از رابط کاربری ممکن است.

## ۴. Sync و Conflict

برای هر جدول یکی از سه حالت `none` (One-Time)، `manual` یا `auto` انتخاب می‌شود.

- **auto:** با `tablepress_event_saved_table` یک رویداد پس‌زمینه زمان‌بندی می‌شود. اگر Action Scheduler موجود باشد از آن استفاده می‌شود، وگرنه از WP-Cron.
- **تشخیص تغییر:** دو اثرانگشت مقایسه می‌شوند: `last_source_checksum` و `last_target_checksum`.
- **تعارض:** اگر هر دو طرف تغییر کرده باشند، هیچ چیز بازنویسی نمی‌شود و کاربر یکی را انتخاب می‌کند:
  - `take_source`: محتوای منبع جایگزین می‌شود (اول یک Revision ذخیره می‌شود).
  - `keep_tablex`: محتوای TableX می‌ماند.
- **حذف یا تغییر شناسه در منبع:** اگر جدول TablePress حذف شود، جدول TableX باقی می‌ماند و لینک آن `orphaned` می‌شود. اگر شناسه TablePress عوض شود، لینک به‌روز می‌شود.

## ۵. نمایش

- شورت‌کد `[tablex id="12"]`.
- اگر TablePress غیرفعال باشد، شورت‌کد `[table id=X /]` به جدول منتقل‌شده نگاشت می‌شود و پست‌های قدیمی بدون تغییر کار می‌کنند. این رفتار با گزینه `tablex_tablepress_shortcode_compat` کنترل می‌شود.
- خروجی سمت سرور است و پشتیبانی می‌کند از: هدر و فوتر چندردیفه، ردیف و ستون مخفی، ادغام سلول‌ها و کلاس‌های CSS.
- خروجی کش می‌شود. CSS فقط وقتی بارگذاری می‌شود که شورت‌کد در صفحه باشد.
- سلول‌ها به‌صورت پیش‌فرض با `wp_kses_post` فیلتر می‌شوند (فیلتر `tablex_cell_kses`).

## ۶. امنیت

- همه APIها با capability محافظت می‌شوند (پیش‌فرض `manage_options`، فیلتر `tablex_capability`). احراز هویت با nonce از نوع `wp_rest` است.
- همه کوئری‌ها prepared هستند و نام ستون‌ها whitelist شده‌اند.
- رابط ادمین فقط از `textContent` استفاده می‌کند و `innerHTML` ندارد. محتوای خام سلول‌ها در پیش‌نمایش به‌صورت متن نمایش داده می‌شود.
- حذف جدول تأیید دوطرفه دارد: در کلاینت `confirm()` و در سرور پارامتر `confirm=true`.
- Uninstall داده‌ها را فقط با opt-in پاک می‌کند.

## ۷. نصب

پوشه `tablex` را در `wp-content/plugins` کپی و افزونه را فعال کنید. صفحه **TableX → Import** را باز کنید. Composer لازم نیست. برای lint از `composer install && composer lint` استفاده کنید.

## ۸. وضعیت آزمون

تست End-to-End روی وردپرس واقعی و TablePress نسخه‌های 1.14، 2.4.4 و 3.5.1 اجرا می‌شود. آخرین اجرا ۵۱۷ تست داشت و همه پاس شدند.

- گزارش هسته: [docs/AUDIT-REPORT.md](docs/AUDIT-REPORT.md)
- گزارش ویرایشگر: [docs/PHASE-1-EDITOR.md](docs/PHASE-1-EDITOR.md)

اجرای تست‌ها (Docker لازم است):

```
tests/e2e/fetch-tablepress.sh
tests/e2e/run-suite.sh 3.5.1
```

> نسخه فعلی: **0.3.0** — سازنده: alirezamoghimian — گزارش نسخه: [docs/RELEASE-0.3.0.md](docs/RELEASE-0.3.0.md). فایل `readme.txt` مرجع رسمی مخزن وردپرس است.

## ۹. فازها

- ✅ **هسته و انتقال TablePress**
- ✅ **فاز ۱: Table Editor** — جزئیات در [docs/PHASE-1-EDITOR.md](docs/PHASE-1-EDITOR.md)
- ✅ **فاز ۲:** Design Studio و Customization — جزئیات در [docs/PHASE-2-DESIGN.md](docs/PHASE-2-DESIGN.md)
- ✅ **فاز ۳:** ویجت Elementor (در انتظار تست داخل المنتور روی سایت واقعی)
- ⏳ **فاز ۴:** بلاک Gutenberg
- ⏳ **فاز ۵:** SEO Intelligence
- ⏳ **فاز ۶:** Responsive Engine
- ⏳ **فاز ۷:** Search، Sorting و Pagination
- ⏳ **فاز ۸:** Performance، Minification و Security Hardening
