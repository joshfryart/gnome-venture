"""Makes the app's one lasting signing key from the repository secret GV_SIGN_PHRASE. The same phrase always gives the same key and the same
certificate, so whoever keeps the phrase can always sign updates. The phrase must never change: phones refuse an update with another certificate.
Usage: GV_SIGN_PHRASE=... GV_KEYSTORE_PASS=... signing_key.py <out.p12>     (needs cryptography)
       GV_SIGN_PHRASE=... signing_key.py --check"""
import datetime, hashlib, os, sys
phrase = os.environ.get('GV_SIGN_PHRASE', '').strip()
if len(phrase) < 40 or len(set(phrase)) < 12:
    sys.exit('::error::The repository secret GV_SIGN_PHRASE is missing or too simple. It needs 40 or more random letters and digits.' if phrase
             else '::error::The repository secret GV_SIGN_PHRASE is missing.')
if sys.argv[1] == '--check': print('the signing phrase is there'); sys.exit()
from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec
from cryptography.hazmat.primitives.serialization import pkcs12
from cryptography.x509.oid import NameOID
# never change anything below: another number means another key
N = 0xFFFFFFFF00000000FFFFFFFFFFFFFFFFBCE6FAADA7179E84F3B9CAC2FC632551  # the order of P-256
raw = hashlib.scrypt(phrase.encode(), salt=b'ca.gnomeventure.game signing key 1', n=2**18, r=8, p=1, maxmem=2**29, dklen=48)
key = ec.derive_private_key(int.from_bytes(raw, 'big') % (N - 1) + 1, ec.SECP256R1())
name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, 'Gnome Venture')])
day = datetime.datetime(2026, 12, 1, tzinfo=datetime.timezone.utc)
cert = (x509.CertificateBuilder().subject_name(name).issuer_name(name).public_key(key.public_key()).serial_number(1)
        .not_valid_before(day).not_valid_after(day.replace(year=2076)).sign(key, hashes.SHA256(), ecdsa_deterministic=True))
with open(os.open(sys.argv[1], os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600), 'wb') as f:
    f.write(pkcs12.serialize_key_and_certificates(b'gnome', key, cert, None, serialization.BestAvailableEncryption(os.environ['GV_KEYSTORE_PASS'].encode())))
print('certificate SHA-256', cert.fingerprint(hashes.SHA256()).hex())
