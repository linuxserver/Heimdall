#!/usr/bin/env bash
# Usage: ghcr-tag-exists.sh <image:tag>. Prints "true" or "false".
# Only docker's "manifest unknown" means "not published". Any other error (auth,
# network, GHCR 5xx) is retried, then fails the job, so a blip can never look like
# a missing tag and let publish rebuild one that already exists.
set -euo pipefail
ref=$1
for attempt in 1 2 3; do
  if err=$(docker manifest inspect "$ref" 2>&1 >/dev/null); then echo true; exit 0; fi
  if grep -q 'manifest unknown' <<<"$err"; then echo false; exit 0; fi
  echo "attempt $attempt for $ref: $err" >&2
  [ "$attempt" -lt 3 ] && sleep $((attempt * 10))
done
echo "::error::could not tell whether $ref is in GHCR; refusing to guess" >&2
exit 1
