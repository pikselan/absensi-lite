"""Integrasi MySQL dua instansi: python3 tests/isolation.py tenant-test-a tenant-test-b.
Memakai dua DB absensi_test_* KOSONG; fixtures dipertahankan. Jangan gunakan di produksi.
"""
import pathlib
import subprocess
import sys

root = pathlib.Path(__file__).resolve().parents[1]
if len(sys.argv) != 3 or sys.argv[1] == sys.argv[2]:
    raise SystemExit('Usage: python3 tests/isolation.py tenant-test-a tenant-test-b')
tenants = sys.argv[1:]

def run(tenant, code):
    import os
    env = dict(os.environ, TENANT_ID=tenant)
    result = subprocess.run(['php', '-r', code], cwd=root, env=env, capture_output=True, text=True, check=True)
    if 'FAIL' in result.stdout or 'Fatal error' in result.stdout:
        raise RuntimeError(result.stdout)
    return result.stdout

# Validasi nama kedua database sebelum penulisan; integrasi menolak DB berisi.
for tenant in tenants:
    code = "require 'config/tenancy.php'; $t=tenant_context(); if (!str_starts_with($t['db_name'],'absensi_test_')) { throw new RuntimeException('DB uji wajib absensi_test_*'); } echo 'ok';"
    assert run(tenant, code) == 'ok'
for tenant in tenants:
    import os
    result = subprocess.run(['php', 'tests/integration.php'], cwd=root, env=dict(os.environ, TENANT_ID=tenant), capture_output=True, text=True, check=True)
    assert '12 pemeriksaan integrasi lulus.' in result.stdout, result.stdout
# IDs/UIDs/transaction IDs intentionally overlap across the two databases.
run(tenants[0], "require 'config/database.php'; get_db()->exec(\"INSERT INTO members(member_code,full_name) VALUES ('ONLY-A','Rahasia A')\"); echo 'ok';")
assert run(tenants[1], "require 'config/database.php'; echo get_db()->query(\"SELECT COUNT(*) FROM members WHERE member_code='ONLY-A'\")->fetchColumn();") == '0'
print('PASS: data anggota A tidak terlihat melalui koneksi B')
for tenant in tenants:
    assert run(tenant, "require 'config/database.php'; echo get_db()->query(\"SELECT COUNT(*) FROM attendance_records WHERE transaction_id='test-transaction-001'\")->fetchColumn();") == '1'
print('PASS: UID dan Transaction ID sama independen per instansi')
# Distinct tokens: the B device row must never verify the token issued for A.
code = "require 'config/database.php'; $s=get_db()->prepare('UPDATE devices SET token_hash=?'); $s->execute([password_hash('isolation-token-a', PASSWORD_DEFAULT)]); echo 'ok';"
assert run(tenants[0], code) == 'ok'
assert run(tenants[1], "require 'config/database.php'; $h=get_db()->query('SELECT token_hash FROM devices LIMIT 1')->fetchColumn(); echo password_verify('isolation-token-a',$h) ? 'FAIL' : 'denied';") == 'denied'
print('PASS: token perangkat A tidak valid di DB B')
print('Uji integrasi dua instansi selesai; fixtures dipertahankan.')
