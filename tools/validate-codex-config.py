#!/usr/bin/env python3

import sys
from pathlib import Path

try:
	import tomllib
except ModuleNotFoundError:
	sys.exit("Codex configuration validation requires Python 3.11+ (tomllib).")


def read_toml(path: Path, root: Path, errors: list[str]) -> dict:
	try:
		return tomllib.loads(path.read_text(encoding="utf-8"))
	except (OSError, UnicodeError, tomllib.TOMLDecodeError) as error:
		errors.append(f"{path.relative_to(root)}: {error}")
		return {}


def validate(root: Path) -> list[str]:
	errors = []
	config = read_toml(root / ".codex/config.toml", root, errors)
	if errors:
		return errors

	if config.get("allow_login_shell") is not False:
		errors.append("allow_login_shell must be false")

	name = config.get("default_permissions")
	profiles = config.get("permissions")
	profile = profiles.get(name) if isinstance(profiles, dict) and isinstance(name, str) else None
	if not isinstance(profile, dict) or not name:
		errors.append("default_permissions must select a defined permissions profile")
		return errors
	if profile.get("extends") != ":workspace":
		errors.append("The active permissions profile must extend :workspace")

	filesystem = profile.get("filesystem")
	rules = filesystem.get(":workspace_roots") if isinstance(filesystem, dict) else None
	for path in (
		"config/config.local.neon",
		"docker/config-docker.local.neon",
		".codex/github-mcp-headers.local.json",
	):
		if not isinstance(rules, dict) or rules.get(path) != "deny":
			errors.append(f"The active permissions profile must deny access to {path}")
	return errors


def main() -> int:
	errors = validate(Path(__file__).resolve().parent.parent)
	if errors:
		print("Codex configuration validation failed:", file=sys.stderr)
		for error in errors:
			print(f"- {error}", file=sys.stderr)
		return 1

	print("Validated Codex TOML, login shell policy and workspace file restrictions.")
	return 0


if __name__ == "__main__":
	sys.exit(main())
