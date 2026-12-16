"""ACT-03: isolated real-browser contract. Run after npm run build."""
import json
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import time
import urllib.request

from playwright.sync_api import sync_playwright, expect

ROOT = Path(__file__).resolve().parents[3]


def login(page, base, email):
    page.goto(base + '/login')
    page.locator('input[type=email]').fill(email)
    page.locator('input[type=password]').fill('activation-test-password')
    page.locator('button[type=submit]').click()
    page.wait_for_url('**/admin' if email.startswith('founder') else '**/dashboard')


def main():
    if (ROOT / 'bootstrap/cache/config.php').exists() or (ROOT / 'public/hot').exists():
        raise RuntimeError('Use uncached config and built assets before running the isolated browser harness')
    with tempfile.TemporaryDirectory(prefix='neezor-activation-browser-') as temporary:
        database = Path(temporary) / 'browser.sqlite'
        database.touch()
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            port = listener.getsockname()[1]
        base = f'http://127.0.0.1:{port}'
        env = os.environ | {'APP_ENV': 'testing', 'APP_URL': base, 'DB_CONNECTION': 'sqlite',
                            'DB_DATABASE': str(database), 'DB_URL': '', 'SESSION_DRIVER': 'database',
                            'CACHE_STORE': 'array', 'QUEUE_CONNECTION': 'sync', 'BILLING_DRIVER': 'manual',
                            'MAIL_MAILER': 'array', 'RECAPTCHA_SECRET_KEY': '', 'RECAPTCHA_SITE_KEY': ''}
        subprocess.run(['php', 'artisan', 'migrate', '--force'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL)
        subprocess.run(['php', 'tests/Browser/activation/seed.php'], cwd=ROOT, env=env, check=True)
        with open(Path(temporary) / 'server.log', 'w') as log:
            server = subprocess.Popen(['php', 'artisan', 'serve', '--host=127.0.0.1', f'--port={port}', '--no-reload'], cwd=ROOT, env=env, stdout=log, stderr=log)
            try:
                for attempt in range(100):
                    try:
                        urllib.request.urlopen(base + '/login', timeout=1)
                        break
                    except OSError:
                        time.sleep(.1)
                with sync_playwright() as playwright:
                    browser = playwright.chromium.launch(executable_path='/usr/bin/google-chrome', headless=True, args=['--no-sandbox'])
                    context = browser.new_context()
                    context.route('**/*', lambda route: route.continue_() if route.request.url.startswith(base) else route.abort())
                    page = context.new_page()
                    # 1: Public catalog promises unlimited customers.
                    page.goto(base)
                    expect(page.get_by_text('Clientes ilimitados', exact=True)).to_be_visible()
                    login(page, base, 'founder@example.test')
                    page.goto(base + '/admin/billing/plans')
                    # 2: Admin creation has no customer input and sends no finite cap.
                    page.get_by_role('button', name='Add Plan', exact=True).click()
                    expect(page.get_by_text('Max Customers', exact=True)).to_have_count(0)
                    expect(page.locator('input[type=number]')).to_have_count(4)
                    page.get_by_placeholder('e.g., basic', exact=True).fill('browser-plan')
                    page.get_by_placeholder('e.g., Basic', exact=True).fill('Browser Plan')
                    page.get_by_placeholder('e.g., 49,90', exact=True).fill('59,90')
                    with page.expect_request(lambda request: request.method == 'POST' and request.url.endswith('/api/admin/billing/plans')) as submitted:
                        page.get_by_role('button', name='Save', exact=True).click()
                    payload = submitted.value.post_data_json
                    assert payload['features'].get('max_customers') is None, payload
                    row = page.get_by_role('row').filter(has_text='Browser Plan')
                    expect(row).to_be_visible()
                    expect(row.get_by_text('Clientes ilimitados', exact=True)).to_be_visible()
                    # 3: Editing likewise has no finite customer field or payload.
                    row.get_by_role('button', name='Edit Price', exact=True).click()
                    expect(page.get_by_text('Max Customers', exact=True)).to_have_count(0)
                    with page.expect_request(lambda request: request.method == 'PUT' and '/api/admin/billing/plans/' in request.url) as edited:
                        page.get_by_role('button', name='Save Price', exact=True).click()
                    assert edited.value.post_data_json['features'].get('max_customers') is None
                    expect(page.get_by_role('button', name='Save Price', exact=True)).to_have_count(0)
                    context.close()
                    context = browser.new_context()
                    context.route('**/*', lambda route: route.continue_() if route.request.url.startswith(base) else route.abort())
                    page = context.new_page()
                    # 4: Tenant portal keeps actual usage and unlimited representation.
                    login(page, base, 'owner@example.test')
                    page.goto(base + '/billing')
                    expect(page.get_by_text('Clientes ilimitados em todos os planos. Acompanhe seu uso atual.', exact=True)).to_be_visible()
                    expect(page.get_by_text('3 / ∞', exact=True)).to_be_visible()
                    snapshot = page.request.get(base + '/api/billing/snapshot').json()
                    assert snapshot['caps']['customers'] is None
                    assert snapshot['usage']['customers'] == 3
                    assert snapshot['caps']['professionals'] == 5
                    browser.close()
                print(json.dumps({'scenarios': 4, 'passed': 4, 'database': 'temporary sqlite', 'gateway': 'manual'}))
            finally:
                server.terminate()
                server.wait(timeout=10)


if __name__ == '__main__':
    main()
