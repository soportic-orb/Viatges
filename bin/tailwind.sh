#!/usr/bin/env bash
# Compila el CSS amb el CLI standalone de Tailwind (sense Node).
# El CSS resultant (public/assets/css/app.css) es versiona: el servidor no necessita Tailwind.
#
# Ús: bin/tailwind.sh           compila i minifica
#     bin/tailwind.sh --watch   recompila en cada canvi (desenvolupament)
set -euo pipefail

VERSION="v4.3.5"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BIN="$ROOT/tools/tailwindcss-$VERSION"

if [[ ! -x "$BIN" ]]; then
  case "$(uname -s)-$(uname -m)" in
    Linux-x86_64) ASSET="tailwindcss-linux-x64" ;;
    Linux-aarch64) ASSET="tailwindcss-linux-arm64" ;;
    Darwin-arm64) ASSET="tailwindcss-macos-arm64" ;;
    Darwin-x86_64) ASSET="tailwindcss-macos-x64" ;;
    *) echo "Plataforma no suportada: $(uname -s)-$(uname -m)" >&2; exit 1 ;;
  esac
  mkdir -p "$ROOT/tools"
  echo "Descarregant Tailwind $VERSION ($ASSET)…"
  curl -fsSL -o "$BIN" "https://github.com/tailwindlabs/tailwindcss/releases/download/$VERSION/$ASSET"
  chmod +x "$BIN"
fi

cd "$ROOT"
if [[ "${1:-}" == "--watch" ]]; then
  exec "$BIN" -i resources/css/app.css -o public/assets/css/app.css --watch
else
  exec "$BIN" -i resources/css/app.css -o public/assets/css/app.css --minify
fi
