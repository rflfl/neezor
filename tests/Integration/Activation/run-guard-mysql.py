"""Run the guard suite against a disposable MySQL 8.4 container only."""
import json
import os
from pathlib import Path
import secrets
import subprocess
import tempfile
import time

root = Path(__file__).resolve().parents[3]
name = 'neezor-activation-guard-' + secrets.token_hex(6)
env = os.environ.copy()
env['MYSQL_ROOT_PASSWORD'] = secrets.token_urlsafe(24)
container = False
try:
    subprocess.run(['docker', 'run', '-d', '--rm', '--name', name,
                    '-e', 'MYSQL_ROOT_PASSWORD', '-e', 'MYSQL_DATABASE=activation',
                    '-e', 'MYSQL_ROOT_HOST=%', '-p', '127.0.0.1::3306', 'mysql:8.4'],
                   env=env, check=True, stdout=subprocess.DEVNULL)
    container = True
    port = subprocess.check_output(['docker', 'port', name, '3306/tcp'], text=True).strip().split(':')[-1]
    with tempfile.TemporaryDirectory(prefix='neezor-guard-mysql-') as private:
        config = Path(private) / 'connection.json'
        config.write_text(json.dumps({'driver': 'mysql', 'host': '127.0.0.1', 'port': port,
                                      'database': 'activation', 'username': 'root',
                                      'password': env['MYSQL_ROOT_PASSWORD'], 'prefix': '',
                                      'charset': 'utf8mb4', 'collation': 'utf8mb4_unicode_ci'}))
        config.chmod(0o600)
        probe = '$c=json_decode(file_get_contents($argv[1]),true);try{new PDO("mysql:host=127.0.0.1;port=".$c["port"].";dbname=activation",$c["username"],$c["password"]);exit(0);}catch(Throwable $e){exit(1);}'
        deadline = time.monotonic() + 90
        while subprocess.run(['php', '-r', probe, str(config)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL).returncode:
            if time.monotonic() > deadline:
                raise RuntimeError('Disposable MySQL readiness timeout')
            time.sleep(0.5)
        run_env = os.environ.copy()
        run_env['ACTIVATION_GUARD_MYSQL_CONFIG'] = str(config)
        subprocess.run(['php', 'artisan', 'test', '--exclude-group=asaas-sandbox',
                        '--filter=OrganizationWriteGuardIntegrationTest'], cwd=root, env=run_env, check=True)
finally:
    if container:
        subprocess.run(['docker', 'rm', '-f', name], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=False)
