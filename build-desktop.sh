#!/usr/bin/env bash
set -euo pipefail

if [[ "${1:-}" == "--help" ]]; then
	printf '%s\n' \
		'Usage: ./build-desktop.sh' \
		'Build a local ad-hoc-signed macOS arm64 application and ZIP.' \
		'Runs npm ci, checks, compilation, and packaging.' \
		'Output: clients/desktop/artifacts/'
	exit 0
fi

if [[ $# -ne 0 ]]; then
	printf '%s\n' 'Unknown argument. Use --help for usage.' >&2
	exit 1
fi

if [[ "$(uname -s)" != "Darwin" ]]; then
	printf '%s\n' 'The desktop build requires macOS.' >&2
	exit 1
fi

DESKTOP_REPO_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
cd "$DESKTOP_REPO_DIR/clients/desktop"

npm ci
npm run check
npm run build
npm run package:mac

ARTIFACTS_DIR="$PWD/artifacts/"
if [[ -t 1 && "${TERM:-}" != dumb ]]; then
	ARTIFACTS_URL="$(node -p 'require("node:url").pathToFileURL(process.argv[1]).href' "$ARTIFACTS_DIR")"
	# Keep the URL visible for terminals that detect links but ignore OSC 8.
	printf 'Desktop build ready: \033]8;;%s\033\\%s\033]8;;\033\\\n' "$ARTIFACTS_URL" "$ARTIFACTS_URL"
else
	printf 'Desktop build ready: %s\n' "$ARTIFACTS_DIR"
fi
