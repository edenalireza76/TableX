#!/usr/bin/env bash
# Regenerates languages/: POT → fa_IR .po (from tests/i18n/fa_IR.py) → .mo, .l10n.php, JS JSON.
# Requires Docker (wordpress:cli image) and Python 3. Run from anywhere.
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/../.."
ROOT="$(pwd -W 2>/dev/null || pwd)"
WP="docker run --rm --user 0 -v ${ROOT}:/src --entrypoint wp wordpress:cli-php8.2"
rm -f languages/tablex-fa_IR*.json
$WP i18n make-pot /src /src/languages/tablex.pot --slug=tablex --domain=tablex --package-name=TableX --exclude=tests,vendor,languages,docs --allow-root
PYTHONIOENCODING=utf-8 python tests/i18n/build-po.py
docker run --rm --user 0 -v "${ROOT}:/src" --entrypoint sh wordpress:cli-php8.2 -c 'cd /src/languages && wp i18n make-mo tablex-fa_IR.po --allow-root && wp i18n make-php tablex-fa_IR.po --allow-root && wp i18n make-json tablex-fa_IR.po --no-purge --allow-root'
ls languages
