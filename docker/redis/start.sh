#!/bin/sh
set -eu
: "${REDIS_PASSWORD:?Set REDIS_PASSWORD}"
umask 077
# ACL hash avoids special-character/newline injection and plaintext credentials in argv/files.
password_hash=$(printf '%s' "$REDIS_PASSWORD" | sha256sum | cut -d ' ' -f 1)
printf '%s\n' 'user default off' "user app on #$password_hash ~mya_* +@all -@admin -@dangerous +info +eval +evalsha +script|load +script|exists" > /tmp/mya-users.acl
chown redis:redis /tmp/mya-users.acl
# Memory ceiling: when full, evict only keys with a TTL (cache, sessions), never Horizon jobs.
maxmemory="${REDIS_MAXMEMORY:-512mb}"
case "$maxmemory" in
  *[!0-9kmgbKMGB]*|'') echo "REDIS_MAXMEMORY must look like 512mb" >&2; exit 1 ;;
esac
exec /usr/local/bin/docker-entrypoint.sh redis-server --appendonly yes --aclfile /tmp/mya-users.acl \
  --maxmemory "$maxmemory" --maxmemory-policy volatile-lru
