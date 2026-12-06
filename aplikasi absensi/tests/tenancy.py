"""Tes routing tenant fail-closed tanpa database. python3 tests/tenancy.py [php runtime ...]"""
import json
import os
import pathlib
import subprocess
import sys
import tempfile

root = pathlib.Path(__file__).resolve().parents[1]
runtime = sys.argv[1:] or ['php']
entry = dict(name='Kantor A', active=True, db_host='127.0.0.1', db_port='3306', db_name='absensi_test_a', db_user='test_a', db_pass='not-production')
registry = {'kantor-a': entry, 'kantor-b': dict(entry, name='Kantor B', db_name='absensi_test_b', db_user='test_b'), 'nonaktif': dict(entry, active=False, db_name='absensi_test_inactive')}
# File sementara dalam workspace agar kompatibel runtime PHP WASM yang hanya mount cwd.
with tempfile.TemporaryDirectory(prefix='tenancy-', dir=root / 'storage') as directory:
    filename = pathlib.Path(directory) / 'registry.json'
    filename.write_text(json.dumps(registry))
    env = dict(os.environ, TENANTS_FILE=str(filename), TENANT_ID='')
    cases = [
        ('A memilih DB A', "echo tenant_context('kantor-a')['db_name'];", 'absensi_test_a'),
        ('B memilih DB B', "echo tenant_context('kantor-b')['db_name'];", 'absensi_test_b'),
        ('tanpa tenant ditolak', "try { tenant_context(); } catch (DomainException $e) { echo 'denied'; }", 'denied'),
        ('tenant asing ditolak', "try { tenant_context('asing'); } catch (DomainException $e) { echo 'denied'; }", 'denied'),
        ('tenant nonaktif ditolak', "try { tenant_context('nonaktif'); } catch (DomainException $e) { echo 'denied'; }", 'denied'),
        ('path injection ditolak', "try { tenant_context('../kantor-a'); } catch (DomainException $e) { echo 'denied'; }", 'denied'),
        ('tidak bisa ganti tenant dalam request', "tenant_context('kantor-a'); try { tenant_context('kantor-b'); } catch (RuntimeException $e) { echo 'denied'; }", 'denied'),
        ('GET tidak memilih tenant', "$_GET['tenant_id']='kantor-a'; try { tenant_context(); } catch (DomainException $e) { echo 'denied'; }", 'denied'),
    ]
    for label, code, expected in cases:
        result = subprocess.run(runtime + ['-r', "require 'config/tenancy.php'; " + code], cwd=root, env=env, capture_output=True, text=True, check=True)
        assert result.stdout == expected, (label, result.stdout, result.stderr)
        print('PASS:', label)
    registry['kantor-b']['db_name'] = 'absensi_test_a'
    filename.write_text(json.dumps(registry))
    result = subprocess.run(runtime + ['-r', "require 'config/tenancy.php'; try { tenant_registry(); } catch (RuntimeException $e) { echo 'denied'; }"], cwd=root, env=env, capture_output=True, text=True, check=True)
    assert result.stdout == 'denied', result.stdout
    print('PASS: dua instansi menunjuk DB sama ditolak')
print('9 pemeriksaan tenancy lulus.')
