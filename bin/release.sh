#!/usr/bin/env bash
# Build and sign Pillbox releases. Needs bash, git and OpenSSL 3 (no PHP).
#
#   bin/release.sh keygen [--no-passphrase]   make the release signing key (once) and print its public key
#   bin/release.sh build 1.3.5                pillbox-1.3.5.zip and .zip.sig in dist/, from the tag v1.3.5
#   bin/release.sh publish 1.3.5 [notes.md]   create the GitHub release and attach both files (needs GITHUB_TOKEN)
#   bin/release.sh sign FILE                  sign any file (FILE.sig)
#   bin/release.sh verify FILE [FILE.sig]     check a signature against the key in src/updater.php
#
# The private key lives outside the repository: $PILLBOX_RELEASE_KEY, or ~/.config/pillbox/release-signing-key.pem.
# Keep a copy somewhere safe (e.g. a password manager): without it, installs can't take updates from the updater.
# The public key goes in RELEASE_PUBLIC_KEY in src/updater.php; installed copies only accept zips it verifies.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
KEY="${PILLBOX_RELEASE_KEY:-$HOME/.config/pillbox/release-signing-key.pem}"
REPO="${PILLBOX_GITHUB_REPO:-MichelleFindlay/pillbox}"
DIST="$ROOT/dist"
# DER header of an Ed25519 public key (RFC 8410): the 32 raw key bytes follow it.
ED25519_SPKI_PREFIX='\x30\x2a\x30\x05\x06\x03\x2b\x65\x70\x03\x21\x00'

die() { echo "release.sh: $*" >&2; exit 1; }
need() { command -v "$1" >/dev/null 2>&1 || die "$1 is needed for this."; }
need openssl

# The base64 public key of a private key file.
public_key_of() { openssl pkey -in "$1" -pubout -outform DER | tail -c 32 | base64 | tr -d '\n'; }

# The public key in src/updater.php (of the working tree, or of a git revision).
code_public_key() {
    local src
    if [[ -n "${1:-}" ]]; then src="$(git -C "$ROOT" show "$1:src/updater.php")"; else src="$(cat "$ROOT/src/updater.php")"; fi
    sed -n "s/^const RELEASE_PUBLIC_KEY = '\([A-Za-z0-9+\/=]*\)';.*/\1/p" <<<"$src"
}

# sign FILE: writes FILE.sig (the base64 Ed25519 signature, one line), padded with newlines to 1010 bytes:
# the updater in 1.3.5 and 1.3.6 refuses a download under 1000 bytes (verifying ignores the newlines).
SIG_PAD_BYTES=1010
sign() {
    local file="$1" d
    [[ -f "$file" ]] || die "No such file: $file"
    [[ -f "$KEY" ]] || die "No signing key at $KEY: run \"bin/release.sh keygen\" first, or set PILLBOX_RELEASE_KEY."
    d="$(mktemp -d)"
    if ! openssl pkeyutl -sign -inkey "$KEY" -rawin -in "$file" -out "$d/sig.bin"; then rm -rf "$d"; die "Signing failed."; fi
    { base64 <"$d/sig.bin" | tr -d '\n'; echo; } >"$file.sig"
    head -c $((SIG_PAD_BYTES - $(wc -c <"$file.sig"))) /dev/zero | tr '\0' '\n' >>"$file.sig"
    rm -rf "$d"
    echo "Signed: $file.sig"
}

# verify FILE SIG PUBLICKEY_B64: exit 0 if the signature is good.
verify() {
    local file="$1" sig="$2" pub="$3" d
    [[ -n "$pub" ]] || die "No public key to check against (RELEASE_PUBLIC_KEY in src/updater.php is empty)."
    d="$(mktemp -d)"
    { printf '%b' "$ED25519_SPKI_PREFIX"; printf '%s' "$pub" | base64 -d; } >"$d/pub.der"
    tr -d '\n\r ' <"$sig" | base64 -d >"$d/sig.bin"
    if openssl pkey -pubin -inform DER -in "$d/pub.der" -out "$d/pub.pem" 2>/dev/null \
        && openssl pkeyutl -verify -pubin -inkey "$d/pub.pem" -rawin -in "$file" -sigfile "$d/sig.bin" >/dev/null 2>&1; then
        rm -rf "$d"; return 0
    fi
    rm -rf "$d"; return 1
}

version_arg() {
    local v="${1:-}"
    [[ -n "$v" ]] || v="$(tr -d '[:space:]' <"$ROOT/VERSION")"
    v="${v#v}"
    [[ "$v" =~ ^[0-9]+(\.[0-9]+){0,3}([-+][0-9A-Za-z.]+)?$ ]] || die "\"$v\" isn't a version number like 1.3.5."
    echo "$v"
}

tag_for() {
    if git -C "$ROOT" rev-parse -q --verify "refs/tags/v$1" >/dev/null; then echo "v$1"
    elif git -C "$ROOT" rev-parse -q --verify "refs/tags/$1" >/dev/null; then echo "$1"
    else die "There's no tag v$1 (or $1). Tag the release first: git tag v$1 && git push origin v$1"; fi
}

cmd="${1:-}"; shift || true
case "$cmd" in
keygen)
    [[ -e "$KEY" ]] && die "$KEY already exists. Move it away first if you really mean to replace it (installs would then need the new public key)."
    mkdir -p "$(dirname "$KEY")"; chmod 700 "$(dirname "$KEY")"
    umask 077
    if [[ "${1:-}" == "--no-passphrase" ]]; then
        openssl genpkey -algorithm ed25519 -out "$KEY"
    else
        echo "Choose a passphrase for the key (you'll type it each time you sign a release):"
        openssl genpkey -algorithm ed25519 -aes-256-cbc -out "$KEY"
    fi
    chmod 600 "$KEY"
    echo "Private key: $KEY  (back it up somewhere safe; never commit it)"
    echo "Public key:  $(public_key_of "$KEY")"
    echo "Put the public key in RELEASE_PUBLIC_KEY in src/updater.php."
    ;;
pubkey)
    public_key_of "$KEY"; echo
    ;;
sign)
    [[ $# -ge 1 ]] || die "Usage: bin/release.sh sign FILE"
    sign "$1"
    ;;
verify)
    [[ $# -ge 1 ]] || die "Usage: bin/release.sh verify FILE [FILE.sig]"
    if verify "$1" "${2:-$1.sig}" "${PILLBOX_RELEASE_PUBLIC_KEY:-$(code_public_key)}"; then echo "Good signature: $1"; else die "BAD signature: $1"; fi
    ;;
build)
    need git
    v="$(version_arg "${1:-}")"; tag="$(tag_for "$v")"
    tagged="$(git -C "$ROOT" show "$tag:VERSION" | tr -d '[:space:]')"
    [[ "$tagged" == "$v" ]] || die "VERSION at $tag says $tagged, not $v."
    pub="$(code_public_key "$tag")"
    [[ -n "$pub" ]] || die "RELEASE_PUBLIC_KEY in src/updater.php is empty at $tag, so installs couldn't check this release."
    [[ -f "$KEY" ]] && [[ "$(public_key_of "$KEY")" != "$pub" ]] && die "Your key at $KEY isn't the one in src/updater.php at $tag."
    mkdir -p "$DIST"
    zip="$DIST/pillbox-$v.zip"
    rm -f "$zip" "$zip.sig"
    git -C "$ROOT" archive --format=zip --prefix="pillbox-$v/" -o "$zip" "$tag"
    echo "Built:  $zip ($(wc -c <"$zip" | tr -d ' ') bytes, from $tag)"
    sign "$zip"
    verify "$zip" "$zip.sig" "$pub" || die "The new signature doesn't verify with the public key in the code."
    echo "Checked: the signature verifies with the public key at $tag."
    echo "Next: bin/release.sh publish $v notes.md   (or attach both files to the GitHub release by hand)"
    ;;
publish)
    need curl; need python3
    v="$(version_arg "${1:-}")"; tag="$(tag_for "$v")"; notes="${2:-}"
    zip="$DIST/pillbox-$v.zip"
    [[ -f "$zip" && -f "$zip.sig" ]] || die "Build it first: bin/release.sh build $v"
    verify "$zip" "$zip.sig" "$(code_public_key "$tag")" || die "$zip doesn't verify: build it again."
    [[ -n "${GITHUB_TOKEN:-}" ]] || die "Set GITHUB_TOKEN to a token that can create releases on $REPO (Contents: read and write)."
    [[ -z "$notes" || -f "$notes" ]] || die "No such notes file: $notes"
    api() { curl -fsS -H "Authorization: Bearer $GITHUB_TOKEN" -H 'Accept: application/vnd.github+json' -H 'X-GitHub-Api-Version: 2022-11-28' "$@"; }
    if release="$(api "https://api.github.com/repos/$REPO/releases/tags/$tag" 2>/dev/null)"; then
        echo "Release $tag exists: adding the files to it."
    else
        body="$(python3 -c 'import json,sys; print(json.dumps({"tag_name": sys.argv[1], "name": sys.argv[1], "body": open(sys.argv[2]).read() if sys.argv[2] else ""}))' "$tag" "$notes")"
        release="$(api -X POST "https://api.github.com/repos/$REPO/releases" -d "$body")"
        echo "Created release $tag."
    fi
    upload="$(python3 -c 'import json,sys; print(json.load(sys.stdin)["upload_url"].split("{")[0])' <<<"$release")"
    html="$(python3 -c 'import json,sys; print(json.load(sys.stdin)["html_url"])' <<<"$release")"
    existing="$(python3 -c 'import json,sys; print("\n".join(a["name"] for a in json.load(sys.stdin).get("assets", [])))' <<<"$release")"
    for f in "$zip" "$zip.sig"; do
        name="$(basename "$f")"
        if grep -qxF "$name" <<<"$existing"; then die "$name is already attached to $tag: delete it on GitHub first if you mean to replace it."; fi
        api -X POST -H 'Content-Type: application/octet-stream' --data-binary "@$f" "$upload?name=$name" >/dev/null
        echo "Attached: $name"
    done
    echo "Done: $html"
    ;;
*)
    sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'
    [[ -z "$cmd" ]] || exit 1
    ;;
esac
