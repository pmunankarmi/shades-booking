"""Exercise actual PHP upload parsing; every upstream request is a PHP stub."""
from pathlib import Path
import base64, json, os, socket, subprocess, sys, tempfile, time, urllib.request

php = os.environ.get('PHP_BIN', 'php')
root = Path(__file__).resolve().parent
with socket.socket() as sock:
    sock.bind(('127.0.0.1', 0))
    port = sock.getsockname()[1]
with tempfile.TemporaryFile() as log:
    process = subprocess.Popen([php, '-d', 'upload_max_filesize=3M', '-d', 'post_max_size=17M', '-S', f'127.0.0.1:{port}', str(root / 'membership-upload-fixture.php')], stdout=log, stderr=log)
    try:
        # Local listener startup only; no staging or live request is made.
        for attempt in range(60):
            try:
                with socket.create_connection(('127.0.0.1', port), timeout=.2): break
            except OSError: time.sleep(.05)
        boundary = 'ShadesLocalTestBoundary'
        guest = dict(Index=0, Relationship='Primary', Title='Miss', Forename='FixtureForename', Surname='Test', DoB='1990-01-01', Gender='Female', Phone='0500000000', Email='fixture@example.invalid', IDNo='fixture-identity', IDType='Passport', Nationality='Saudi Arabia', Residency='Jeddah', Address='Fixture', Job='Fixture', Company='Fixture', MemberOther='No', MemberOtherBeach='')
        fields = dict(agreement='true', Package='1', ReviewedPrice='12000', Guests=json.dumps([guest]), HearAbout='Other', Referrer='')
        body = b''
        for name, value in fields.items():
            body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
        png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
        body += f'--{boundary}\r\nContent-Disposition: form-data; name="PrimaryPicture"; filename="fixture.png"\r\nContent-Type: image/png\r\n\r\n'.encode() + png + f'\r\n--{boundary}--\r\n'.encode()
        request = urllib.request.Request(f'http://127.0.0.1:{port}/', data=body, headers={'Content-Type':f'multipart/form-data; boundary={boundary}'})
        with urllib.request.urlopen(request, timeout=20) as response:
            result = response.read().decode()
        assert json.loads(result)['ok'], result
        print('Passed real local multipart/photo parsing, mocked acceptance, duplicate replay and uncertain-result locks. No external requests.')
    except Exception:
        log.seek(0); print(log.read().decode(), file=sys.stderr)
        raise
    finally:
        process.terminate(); process.wait(timeout=5)
