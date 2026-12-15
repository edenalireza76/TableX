#!/usr/bin/env bash
# Downloads the official TablePress releases used by the regression suite.
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p downloads tp
for v in 1.14 2.4.4 3.5.1; do
	[ -d "tp/$v/tablepress" ] && continue
	curl -sSfL -o "downloads/tablepress.$v.zip" "https://downloads.wordpress.org/plugin/tablepress.$v.zip"
	mkdir -p "tp/$v" && (cd "tp/$v" && unzip -q -o "../../downloads/tablepress.$v.zip")
done
echo "TablePress versions ready: $(ls tp)"
