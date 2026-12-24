<?php
// One-off provisioning with the database owner's credentials. Never run in a web request.
function requiredEnv(string $key): string
{
    $value = getenv($key);
    if (!is_string($value) || $value === '') {
        throw new RuntimeException("Missing $key");
    }
    return $value;
}

function dbIdentifier(string $value): string
{
    return '"'.str_replace('"', '""', $value).'"';
}

/** Same allowlist as Eloquent's StoreOwnedWrites (updated_at is maintained by Eloquent). */
function storeOwnedTablePolicy(): array
{
    require_once __DIR__.'/../vendor/autoload.php';
    $tables = array_fill_keys(['inventory_batches', 'inventory_movements', 'orders', 'order_items', 'order_status_history'], []);
    foreach ([
        'products' => \App\Models\Product::class,
        'product_variants' => \App\Models\ProductVariant::class,
        'categories' => \App\Models\Category::class,
        'brands' => \App\Models\Brand::class,
    ] as $table => $model) {
        // The model's policy method is pure; provisioning does not boot Laravel or the runtime DB.
        $instance = (new ReflectionClass($model))->newInstanceWithoutConstructor();
        $tables[$table] = array_merge($instance->storeWebContentFields(), ['updated_at']);
    }
    return $tables;
}

function lockStoreOwnedTables(PDO $pdo, string $role): void
{
    $r = dbIdentifier($role);
    $hasTablePrivilege = $pdo->prepare("SELECT has_table_privilege(?, ?, ?)");
    $hasColumnPrivilege = $pdo->prepare("SELECT has_column_privilege(?, ?, ?, ?)");
    $columnsQuery = $pdo->prepare("SELECT attname FROM pg_attribute WHERE attrelid=CAST(? AS regclass) AND attnum>0 AND NOT attisdropped ORDER BY attnum");
    foreach (storeOwnedTablePolicy() as $table => $allowed) {
        $name = 'public.'.$table;
        $target = 'public.'.dbIdentifier($table);
        $columnsQuery->execute([$name]);
        $columns = $columnsQuery->fetchAll(PDO::FETCH_COLUMN);
        if (!$columns || array_diff($allowed, $columns)) {
            throw new RuntimeException('Store-owned schema is not ready; run migrations as owner first.');
        }
        $columnList = implode(', ', array_map('dbIdentifier', $columns));
        // Table grants dominate column grants; remove both, including any earlier explicit grants.
        $pdo->exec("REVOKE ALL PRIVILEGES ON TABLE $target FROM $r");
        $pdo->exec("REVOKE ALL PRIVILEGES ($columnList) ON TABLE $target FROM $r");
        $pdo->exec("GRANT SELECT ON TABLE $target TO $r");
        if ($allowed) {
            $allowList = implode(', ', array_map('dbIdentifier', $allowed));
            $pdo->exec("GRANT UPDATE ($allowList) ON TABLE $target TO $r");
        }

        // Serial/identity sequences on locked tables are not legitimate runtime write paths.
        $sequences = $pdo->prepare("SELECT n.nspname, c.relname FROM pg_depend d JOIN pg_class c ON c.oid=d.objid
            JOIN pg_namespace n ON n.oid=c.relnamespace WHERE c.relkind='S'
            AND d.classid='pg_class'::regclass AND d.refclassid='pg_class'::regclass
            AND d.refobjid=CAST(? AS regclass) AND d.deptype IN ('a','i')");
        $sequences->execute([$name]);
        foreach ($sequences->fetchAll(PDO::FETCH_ASSOC) as $sequence) {
            $seq = dbIdentifier($sequence['nspname']).'.'.dbIdentifier($sequence['relname']);
            $pdo->exec("REVOKE ALL PRIVILEGES ON SEQUENCE $seq FROM $r");
            $hasSequencePrivilege = $pdo->prepare("SELECT has_sequence_privilege(?, ?, 'USAGE,UPDATE')");
            $hasSequencePrivilege->execute([$role, $seq]);
            if ($hasSequencePrivilege->fetchColumn()) {
                throw new RuntimeException('Unexpected sequence write privilege on Store-owned table.');
            }
        }
        // Refuse the lock instead of claiming success if an unusual PUBLIC or other ACL bypasses it.
        foreach (['INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'] as $privilege) {
            $hasTablePrivilege->execute([$role, $name, $privilege]);
            if ($hasTablePrivilege->fetchColumn()) {
                throw new RuntimeException('Unexpected effective write privilege on Store-owned table.');
            }
        }
        foreach ($columns as $column) {
            foreach (['INSERT', 'UPDATE', 'REFERENCES'] as $privilege) {
                $hasColumnPrivilege->execute([$role, $name, $column, $privilege]);
                $expected = $privilege === 'UPDATE' && in_array($column, $allowed, true);
                if ((bool)$hasColumnPrivilege->fetchColumn() !== $expected) {
                    throw new RuntimeException('Unexpected effective column privilege on Store-owned table.');
                }
            }
        }
    }
    // Legacy orders/history/movements reference users ON DELETE SET NULL. A runtime delete
    // could otherwise mutate historical rows through the FK trigger despite their read-only ACL.
    // User management only deactivates accounts; owner must handle any exceptional deletion.
    $pdo->exec("REVOKE DELETE ON TABLE public.users FROM $r");
    $hasTablePrivilege->execute([$role, 'public.users', 'DELETE']);
    if ($hasTablePrivilege->fetchColumn()) {
        throw new RuntimeException('Unexpected user deletion privilege could alter Store-owned history.');
    }
}

/**
 * Persist lock state in a database-local owner-only schema. It is not a runtime setting the
 * application role may change. Provisioning and lock/unlock run in one owner transaction.
 */
function storeLockState(PDO $pdo, string $owner, string $role, ?bool $requested): bool
{
    $o = dbIdentifier($owner);
    $r = dbIdentifier($role);
    $pdo->query("SELECT pg_advisory_xact_lock(164, 2)")->fetchColumn();
    $pdo->exec("CREATE SCHEMA IF NOT EXISTS mya_runtime_security AUTHORIZATION $o");
    $pdo->exec("REVOKE ALL ON SCHEMA mya_runtime_security FROM PUBLIC, $r");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mya_runtime_security.store_lock (
        singleton boolean PRIMARY KEY CHECK (singleton),
        enabled boolean NOT NULL
    )");
    $pdo->exec("REVOKE ALL ON TABLE mya_runtime_security.store_lock FROM PUBLIC, $r");
    $schemaOwner = $pdo->query("SELECT pg_get_userbyid(nspowner) FROM pg_namespace WHERE nspname='mya_runtime_security'")->fetchColumn();
    $tableOwner = $pdo->query("SELECT pg_get_userbyid(relowner) FROM pg_class WHERE oid='mya_runtime_security.store_lock'::regclass")->fetchColumn();
    if ($schemaOwner !== $owner || $tableOwner !== $owner) {
        throw new RuntimeException('Store lock metadata must be owned by the database owner.');
    }
    $pdo->exec("INSERT INTO mya_runtime_security.store_lock VALUES(true, false) ON CONFLICT DO NOTHING");
    if ($requested !== null) {
        $pdo->exec("UPDATE mya_runtime_security.store_lock SET enabled=".($requested ? 'true' : 'false')." WHERE singleton");
    }
    return (bool)$pdo->query("SELECT enabled FROM mya_runtime_security.store_lock WHERE singleton")->fetchColumn();
}

/** Returns the effective lock mode; null preserves the persisted mode across re-provisioning. */
function provisionApplicationRole(PDO $pdo, string $database, string $owner, string $role, string $password, ?bool $storeLock = null): bool
{
    if (!$pdo->inTransaction()) {
        throw new RuntimeException('Provisioning requires a database owner transaction.');
    }
    if ($owner === $role || !preg_match('/^[a-z][a-z0-9_]{2,62}$/D', $role)) {
        throw new RuntimeException('Use a distinct lowercase application role.');
    }
    if ($pdo->query('SELECT current_database()')->fetchColumn() !== $database || $pdo->query('SELECT current_user')->fetchColumn() !== $owner) {
        throw new RuntimeException('Provision with the correct database owner connection.');
    }
    $r = dbIdentifier($role);
    $db = dbIdentifier($database);
    $o = dbIdentifier($owner);
    // Serialize even initial role creation.
    $pdo->query("SELECT pg_advisory_xact_lock(164, 2)")->fetchColumn();
    $find = $pdo->prepare('SELECT 1 FROM pg_roles WHERE rolname=?');
    $find->execute([$role]);
    if (!$find->fetchColumn()) {
        $pdo->exec("CREATE ROLE $r LOGIN");
    } else {
        $check = $pdo->prepare('SELECT EXISTS(SELECT 1 FROM pg_auth_members WHERE member=(SELECT oid FROM pg_roles WHERE rolname=?))
            OR EXISTS(SELECT 1 FROM pg_class WHERE relowner=(SELECT oid FROM pg_roles WHERE rolname=?))
            OR EXISTS(SELECT 1 FROM pg_namespace WHERE nspowner=(SELECT oid FROM pg_roles WHERE rolname=?))
            OR EXISTS(SELECT 1 FROM pg_proc WHERE proowner=(SELECT oid FROM pg_roles WHERE rolname=?))
            OR EXISTS(SELECT 1 FROM pg_database WHERE datdba=(SELECT oid FROM pg_roles WHERE rolname=?))');
        $check->execute([$role, $role, $role, $role, $role]);
        if ($check->fetchColumn()) {
            throw new RuntimeException('Existing application role must not own objects or inherit other roles.');
        }
    }
    $locked = storeLockState($pdo, $owner, $role, $storeLock);
    // PDO::quote safely quotes the password as a SQL literal; it never enters argv/log output.
    $pdo->exec("ALTER ROLE $r NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD ".$pdo->quote($password));
    $pdo->exec("REVOKE CREATE ON SCHEMA public FROM PUBLIC");
    $pdo->exec("REVOKE TEMPORARY ON DATABASE $db FROM PUBLIC");
    $pdo->exec("REVOKE ALL ON DATABASE $db FROM $r");
    $pdo->exec("GRANT CONNECT ON DATABASE $db TO $r");
    $pdo->exec("REVOKE ALL ON SCHEMA public FROM $r; GRANT USAGE ON SCHEMA public TO $r");
    $pdo->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA public TO $r");
    $pdo->exec("GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA public TO $r");
    $pdo->exec("ALTER DEFAULT PRIVILEGES FOR ROLE $o IN SCHEMA public GRANT SELECT,INSERT,UPDATE,DELETE ON TABLES TO $r");
    $pdo->exec("ALTER DEFAULT PRIVILEGES FOR ROLE $o IN SCHEMA public GRANT USAGE,SELECT ON SEQUENCES TO $r");
    if ($locked) {
        // The broad grant and the restricted ACL become visible together at commit.
        lockStoreOwnedTables($pdo, $role);
    }
    return $locked;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $args = array_slice($argv, 1);
    if ($args !== [] && $args !== ['--lock-store'] && $args !== ['--unlock-store']) {
        fwrite(STDERR, "Usage: php tools/provision-db-role.php [--lock-store|--unlock-store]\n");
        exit(2);
    }
    $pdo = null;
    try {
        $database = requiredEnv('DB_DATABASE');
        $owner = requiredEnv('DB_USERNAME');
        $port = filter_var(getenv('DB_PORT') ?: '5432', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            throw new RuntimeException('Invalid DB_PORT.');
        }
        $pdo = new PDO('pgsql:host='.(getenv('DB_HOST') ?: 'postgres').';port='.$port.';dbname='.$database, $owner, requiredEnv('DB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->beginTransaction();
        $locked = provisionApplicationRole($pdo, $database, $owner, requiredEnv('DB_APP_USERNAME'), requiredEnv('DB_APP_PASSWORD'), $args === [] ? null : $args === ['--lock-store']);
        $pdo->commit();
        echo $locked
            ? "Application DB role provisioned (Store lock ACTIVE; web-content columns writable).\n"
            : "Application DB role provisioned (Store lock INACTIVE; DML only, no schema creation).\n";
    } catch (Throwable $e) {
        if ($pdo && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Do not echo SQL, connection details or a trace: ALTER ROLE carries a password.
        fwrite(STDERR, "Provisioning failed; changes rolled back. Check role ownership, migrations and connectivity.\n");
        exit(1);
    }
}
