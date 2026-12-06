"""Guard API tanpa database. Jalankan dari root aplikasi: python3 tests/api_guards.py.
Argumen opsional: command runtime PHP, contoh python3 tests/api_guards.py php
"""
import json
import pathlib
import subprocess
import sys

root = pathlib.Path(__file__).resolve().parents[1]
runtime = sys.argv[1:] or ['php']
cases = [
    ('method', "$_SERVER['REQUEST_METHOD']='GET';", 405, 'method_not_allowed'),
    ('https', "$_SERVER['REQUEST_METHOD']='POST';", 426, 'https_required'),
    ('content', "putenv('APP_ENV=local'); $_SERVER['REQUEST_METHOD']='POST'; $_SERVER['CONTENT_TYPE']='text/plain';", 415, 'invalid_content_type'),
    ('auth', "putenv('APP_ENV=local'); $_SERVER['REQUEST_METHOD']='POST'; $_SERVER['CONTENT_TYPE']='application/json';", 401, 'unauthorized'),
]
for endpoint in ['device/health', 'device/heartbeat', 'attendance/scan']:
    for name, init, http, status in cases:
        code = "putenv('APP_ENV=production'); $_SERVER['HTTPS']='off'; unset($_SERVER['HTTP_X_FORWARDED_PROTO']); " + init
        code += "register_shutdown_function(function() { fwrite(STDERR, 'HTTP=' . http_response_code()); }); "
        code += f"require 'api/v1/{endpoint}.php';"
        result = subprocess.run(runtime + ['-r', code], cwd=root, capture_output=True, text=True, check=True)
        payload = json.loads(result.stdout)
        assert payload['status'] == status and f'HTTP={http}' in result.stderr, (endpoint, name, result.stdout, result.stderr)
        print('PASS', endpoint, name, http)
print('12 guard API lulus.')
