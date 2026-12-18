"""Run against disposable MySQL 8.4; optional config must describe an isolated temporary server."""
import argparse
import json
import os
from pathlib import Path
import secrets
import subprocess
import tempfile
import time

parser = argparse.ArgumentParser()
parser.add_argument('--isolated-server-config', type=Path)
args = parser.parse_args()

root = Path(__file__).resolve().parents[3]
name = 'neezor-activation-guard-' + secrets.token_hex(6)
env = os.environ.copy()
env['MYSQL_ROOT_PASSWORD'] = secrets.token_urlsafe(24)
container = False
try:
    if args.isolated_server_config:
        connection = json.loads(args.isolated_server_config.read_text())
        if connection.get('host') != '127.0.0.1' or int(connection.get('port', 3306)) == 3306:
            raise RuntimeError('Isolated server must use loopback and a dedicated non-default port')
    else:
        subprocess.run(['docker', 'run', '-d', '--rm', '--tmpfs', '/var/lib/mysql', '--name', name,
                        '-e', 'MYSQL_ROOT_PASSWORD', '-e', 'MYSQL_DATABASE=activation',
                        '-e', 'MYSQL_ROOT_HOST=%', '-p', '127.0.0.1::3306', 'mysql:8.4'],
                       env=env, check=True, stdout=subprocess.DEVNULL)
        container = True
        port = subprocess.check_output(['docker', 'port', name, '3306/tcp'], text=True).strip().split(':')[-1]
        connection = {'driver': 'mysql', 'host': '127.0.0.1', 'port': port,
                      'database': 'activation', 'username': 'root',
                      'password': env['MYSQL_ROOT_PASSWORD'], 'prefix': '',
                      'charset': 'utf8mb4', 'collation': 'utf8mb4_unicode_ci'}
    with tempfile.TemporaryDirectory(prefix='neezor-guard-mysql-') as private:
        config = Path(private) / 'connection.json'
        if args.isolated_server_config:
            connection['database'] = 'activation_' + secrets.token_hex(8)
        config.write_text(json.dumps(connection))
        config.chmod(0o600)
        if args.isolated_server_config:
            admin = '$c=json_decode(file_get_contents($argv[1]),true);$p=new PDO("mysql:host=127.0.0.1;port=".$c["port"],$c["username"],$c["password"]);if(!str_starts_with($p->query("SELECT VERSION()")->fetchColumn(),"8.4.")){throw new RuntimeException("MySQL 8.4 required");}$p->exec($argv[2]." DATABASE `".$c["database"]."`");'
            subprocess.run(['php', '-r', admin, str(config), 'CREATE'], check=True)
        try:
            probe = '$c=json_decode(file_get_contents($argv[1]),true);try{new PDO("mysql:host=127.0.0.1;port=".$c["port"].";dbname=".$c["database"],$c["username"],$c["password"]);exit(0);}catch(Throwable $e){exit(1);}'
            deadline = time.monotonic() + 90
            while subprocess.run(['php', '-r', probe, str(config)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode:
                if time.monotonic() > deadline:
                    raise RuntimeError('Disposable MySQL readiness timeout')
                time.sleep(0.5)
            run_env = os.environ.copy()
            run_env['ACTIVATION_GUARD_MYSQL_CONFIG'] = str(config)
            subprocess.run(['php', 'artisan', 'test', '--exclude-group=asaas-sandbox', '--display-warnings',
                            '--filter=OrganizationWriteGuardIntegrationTest|ConfirmImportIntegrationTest|ManualCatalogIntegrationTest|PublicCustomerIntegrationTest|CatalogConcurrencyIntegrationTest|PlanConcurrencyIntegrationTest|SubscriptionStatusConcurrencyIntegrationTest|OrganizationActivationConcurrencyIntegrationTest'], cwd=root, env=run_env, check=True)
        finally:
            if args.isolated_server_config:
                subprocess.run(['php', '-r', admin, str(config), 'DROP'], check=True)
finally:
    if container:
        subprocess.run(['docker', 'rm', '-f', name], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=False)
