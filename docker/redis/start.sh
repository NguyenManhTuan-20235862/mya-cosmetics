#!/bin/sh
set -eu
: "${REDIS_PASSWORD:?Set REDIS_PASSWORD}"
umask 077
# ACL hash avoids special-character/newline injection and plaintext credentials in argv/files.
password_hash=$(printf '%s' "$REDIS_PASSWORD" | sha256sum | cut -d ' ' -f 1)
printf '%s\n' 'user default off' "user app on #$password_hash ~mya_* +@all -@admin -@dangerous +info +eval +evalsha +script|load +script|exists" > /tmp/mya-users.acl
chown redis:redis /tmp/mya-users.acl
exec /usr/local/bin/docker-entrypoint.sh redis-server --appendonly yes --aclfile /tmp/mya-users.acl
