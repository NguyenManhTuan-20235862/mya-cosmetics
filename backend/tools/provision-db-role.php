<?php
// One-off provisioning with the database owner's credentials. Never run in a web request.
function requiredEnv(string $key): string {
    $value=getenv($key);if(!is_string($value) || $value==='')throw new RuntimeException("Missing $key");return $value;
}
function provisionApplicationRole(PDO $pdo,string $database,string $owner,string $role,string $password): void {
if($owner===$role || !preg_match('/^[a-z][a-z0-9_]{2,62}$/D',$role))throw new RuntimeException('Use a distinct lowercase application role.');
$identifier=fn(string $value)=>'"'.str_replace('"','""',$value).'"';
$r=$identifier($role);$db=$identifier($database);$o=$identifier($owner);
    $find=$pdo->prepare('SELECT 1 FROM pg_roles WHERE rolname=?');$find->execute([$role]);
    if(!$find->fetchColumn())$pdo->exec("CREATE ROLE $r LOGIN");
    else {
        $check=$pdo->prepare('SELECT EXISTS(SELECT 1 FROM pg_auth_members WHERE member=(SELECT oid FROM pg_roles WHERE rolname=?)) OR EXISTS(SELECT 1 FROM pg_class WHERE relowner=(SELECT oid FROM pg_roles WHERE rolname=?)) OR EXISTS(SELECT 1 FROM pg_namespace WHERE nspowner=(SELECT oid FROM pg_roles WHERE rolname=?))');
        $check->execute([$role,$role,$role]);if($check->fetchColumn())throw new RuntimeException('Existing application role must not own objects or inherit other roles.');
    }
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
}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__) {
    $database=requiredEnv('DB_DATABASE');$owner=requiredEnv('DB_USERNAME');
    $pdo=new PDO('pgsql:host='.(getenv('DB_HOST') ?: 'postgres').';port=5432;dbname='.$database,$owner,requiredEnv('DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->beginTransaction();
    try{provisionApplicationRole($pdo,$database,$owner,requiredEnv('DB_APP_USERNAME'),requiredEnv('DB_APP_PASSWORD'));$pdo->commit();echo "Application DB role provisioned (DML only, no schema creation).\n";}
    catch(Throwable $e){$pdo->rollBack();throw new RuntimeException('Provisioning failed; changes rolled back. Check role ownership and connectivity.');}
}
