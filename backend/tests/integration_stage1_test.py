"""Offline Stage 1 checks. No application handlers, database or network are used.

Run: python backend/tests/integration_stage1_test.py --php C:/xampp1/php/php.exe
PHP runs without php.ini, PDO drivers or network/process functions. Test artifacts stay
in a fresh ignored workspace tmp directory; no existing fixtures are modified.
"""
import argparse
import base64
import collections
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--php", required=True)
args = parser.parse_args()
PHP = Path(args.php).resolve()
ARTIFACTS = Path(tempfile.mkdtemp(prefix="integration-stage1-", dir=ROOT / "tmp"))
ENV = dict(os.environ, EQUIPIFY_MAIL_ENABLE_SEND="0", EQUIPIFY_MAIL_TRANSPORT="file",
           EQUIPIFY_SENDMAIL_EXE="", EQUIPIFY_MAIL_FALLBACK="none",
           EQUIPIFY_MAIL_FROM="sender@example.test", EQUIPIFY_MAIL_FROM_NAME="Equipify",
           EQUIPIFY_MAIL_DIRECTORY=str(ARTIFACTS / "mail"),
           EQUIPIFY_DB_NAME="stage1_no_database", EQUIPIFY_DB_PORT="1")
DISABLED = "mail,fsockopen,pfsockopen,stream_socket_client,proc_open,exec,shell_exec,system,passthru,popen,curl_exec"
COMMAND = [str(PHP), "-n", "-d", f"extension_dir={PHP.parent / 'ext'}", "-d", "extension=mbstring",
           "-d", f"disable_functions={DISABLED}", "-d", "display_errors=stderr",
           "-d", f"session.save_path={ARTIFACTS}"]
checks = 0


def check(ok, label):
    global checks
    if not ok:
        raise AssertionError(label)
    checks += 1


def git(*arguments):
    return subprocess.check_output(["git", *arguments], cwd=ROOT).decode("utf-8")


def run_php(code):
    result = subprocess.run(COMMAND, input="<?php\n" + code, text=True, encoding="utf-8",
                            capture_output=True, cwd=ROOT, env=ENV, timeout=20)
    check(result.returncode == 0, "PHP process completed: " + result.stdout + result.stderr)
    return result


def php_path(path):
    return json.dumps(str(path).replace("\\", "/"))


def registry(source):
    encoded = base64.b64encode(source.removeprefix("<?php").encode()).decode()
    code = f"""
require {php_path(ROOT / 'backend/core/Router.php')};
require {php_path(ROOT / 'backend/models/ComplaintModel.php')};
$router = new Router();
eval(base64_decode('{encoded}'));
$property = new ReflectionProperty(Router::class, 'routes');
echo json_encode($property->getValue($router), JSON_THROW_ON_ERROR);
"""
    return json.loads(run_php(code).stdout)


resolved = ["backend/api/index.php", "backend/routes.php", "backend/core/Mailer.php",
            "backend/controllers/PasswordResetController.php"]
for path in resolved:
    result = subprocess.run(COMMAND + ["-l", path], capture_output=True, text=True,
                            cwd=ROOT, env=ENV, timeout=20)
    check(result.returncode == 0, "PHP syntax " + path + ": " + result.stdout + result.stderr)

# The preserved pre-integration route contract must not move when the merge is
# committed or the same reviewed history is fast-forwarded onto another branch.
baseline = registry(git("show", "2a362958281c97ff7630701c6737bcac902ebc2e:backend/routes.php"))
routes_source = (ROOT / "backend/routes.php").read_text(encoding="utf-8")
routes = registry(routes_source)
check(routes[:len(baseline)] == baseline, "All original routes, order, owners and role lists preserved exactly")
profile_roles = ['customer','renting_party','maintenance_tech','delivery_personnel','area_manager','admin']
photo_roles = profile_roles + ['freelance_worker']
additions = [('GET','/profile','ProfileController','show',profile_roles),('PUT','/profile','ProfileController','update',profile_roles),
             ('GET','/profile/photo','ProfileController','showPhoto',photo_roles),('POST','/profile/photo','ProfileController','uploadPhoto',photo_roles),
             ('DELETE','/profile/photo','ProfileController','deletePhoto',photo_roles),('GET','/admin/documents','AdminDocumentController','index',['admin']),
             ('GET','/admin/documents/{id}/file','AdminDocumentController','file',['admin']),
             ('POST','/admin/documents/{id}/verify','AdminDocumentController','verify',['admin']),
             ('POST','/admin/documents/{id}/reject','AdminDocumentController','reject',['admin']),
             ('GET','/customer/wishlist','WishlistController','index',['customer']),
             ('POST','/customer/wishlist','WishlistController','store',['customer']),
             ('DELETE','/customer/wishlist/{equipment_id}','WishlistController','destroy',['customer']),
             ('GET','/admin/dashboard','AdminDashboardController','index',['admin'])]
expected = [{'method':method,'regex':'#^'+re.sub(r'\{(\w+)\}',r'(?P<\1>[^/]+)',path)+'$#','handler':[cls,handler],'roles':roles}
            for method,path,cls,handler,roles in additions]
check(routes[len(baseline):] == expected, "Exactly nine Stage 3, three Wishlist and one authorized Admin dashboard additions")
keys = [(r["method"], r["regex"]) for r in routes]
check(len(keys) == len(set(keys)), "Unique method/path ownership")
normalized = [(r["method"], re.sub(r"\(\?P<\w+>", "(?:", r["regex"])) for r in routes]
check(len(normalized) == len(set(normalized)), "No competing parameter-name variants")

# Exercise the real Router's unavailable-route responses without loading any
# conflicted controller or reaching a model. Response throws instead of exiting.
deferred = [("GET", "/profile"), ("PUT", "/profile"), ("GET", "/profile/photo"),
            ("POST", "/profile/photo"), ("DELETE", "/profile/photo"),
            ("GET", "/admin/documents"), ("GET", "/admin/documents/1/file"),
            ("POST", "/admin/documents/1/verify"), ("POST", "/admin/documents/1/reject"),
            ("POST", "/auth/forgot-password"), ("GET", "/auth/reset-password"),
            ("POST", "/auth/reset-password"), ("POST", "/admin/users/1/status"),
            ("GET", "/deliveries"), ("PUT", "/deliveries/1/status"),
            ("GET", "/profile-extras"), ("GET", "/appointments"),
            ("PUT", "/appointments/1/status"), ("GET", "/conversations"),
            ("POST", "/conversations"), ("GET", "/conversations/1"),
            ("GET", "/messages"), ("POST", "/messages"), ("GET", "/messaging/contacts"),
            ("GET", "/notifications/counts"), ("PUT", "/notifications/read")]
deferred = deferred[9:]  # Stage 3 approves only profile and document review routes.
encoded = base64.b64encode(json.dumps(deferred).encode()).decode()
probe = run_php(f"""
class Response {{ public static function error($message, $status) {{ throw new RuntimeException($message, $status); }} }}
class Auth {{ public static function requireRole($roles) {{ throw new LogicException('Unexpected protected handler'); }} }}
require {php_path(ROOT / 'backend/core/Router.php')};
require {php_path(ROOT / 'backend/models/ComplaintModel.php')};
$router = new Router();
require {php_path(ROOT / 'backend/routes.php')};
$results = [];
foreach (json_decode(base64_decode('{encoded}'), true) as [$method, $path]) {{
    try {{ $router->dispatch($method, $path); throw new LogicException('Unexpected dispatch'); }}
    catch (RuntimeException $e) {{ $results[] = $e->getCode(); }}
}}
echo json_encode($results);
""")
check(json.loads(probe.stdout) == [404] * 16 + [405], "17 still-deferred method/path combinations cannot dispatch")

index = (ROOT / "backend/api/index.php").read_text(encoding="utf-8")
imports = re.findall(r"require_once __DIR__ \. '([^']+)';", index)
check(len(imports) == len(set(imports)), "No duplicate bootstrap imports")
check(index.index("try {") < index.index("../core/Auth.php"), "Dependency parse failures inside generic error boundary")
for controller in ["ProfileController", "AdminDocumentController", "PasswordResetController", "AreaController"]:
    check(f"/../controllers/{controller}.php" in imports, "Compatible import " + controller)
for relative in imports:
    check((ROOT / "backend/api" / relative.lstrip("/")).is_file(), "Bootstrap dependency exists " + relative)

unmerged = set(git("diff", "--name-only", "--diff-filter=U").splitlines())
blocked = sorted(p for p in unmerged if p.startswith("backend/") and p not in resolved)
dependencies = {str((ROOT / "backend/api" / relative.lstrip("/")).resolve()) for relative in imports}
dependencies.add(str(ROOT / "backend/models/UserModel.php"))
for dependency in sorted(dependencies):
    relative = Path(dependency).relative_to(ROOT).as_posix()
    lint = subprocess.run(COMMAND + ["-l", dependency], capture_output=True, text=True,
                          cwd=ROOT, env=ENV, timeout=20)
    check((lint.returncode != 0) == (relative in blocked), "Dependency syntax classification " + relative)
for route in routes:
    cls, method = route["handler"]
    path = f"backend/controllers/{cls}.php"
    source = git("show", f"HEAD:{path}") if path in blocked else (ROOT / path).read_text(encoding="utf-8")
    check(re.search(r"public\s+static\s+function\s+" + re.escape(method) + r"\s*\(", source),
          "Handler source contract " + cls + "::" + method)
    check(f"/../controllers/{cls}.php" in imports, "Handler controller imported " + cls)

# Scan production declarations only. Unresolved files contain alternative class
# bodies and cannot be treated as loadable PHP; they are reported as blocked.
classes = collections.defaultdict(list)
for path in (ROOT / "backend").rglob("*.php"):
    relative = path.relative_to(ROOT).as_posix()
    if relative in blocked or "tests" in path.relative_to(ROOT / "backend").parts:
        continue
    for name in re.findall(r"^\s*(?:(?:final|abstract)\s+)?class\s+(\w+)", path.read_text(encoding="utf-8-sig"), re.M):
        classes[name.lower()].append(relative)
check(not {k: v for k, v in classes.items() if len(v) > 1}, "No duplicate classes in non-conflicted production PHP")
check(classes["mailer"] == ["backend/services/Mailer.php"], "One authoritative Mailer declaration")

# Both include orders must resolve to the same controlled service. Exercise MIME
# adaptation, literal content, failure propagation and disabled-send behavior.
for order in [("core", "services"), ("services", "core")]:
    result = run_php("\n".join(f"require_once {php_path(ROOT / 'backend' / part / 'Mailer.php')};" for part in order) + """
if (PDO::getAvailableDrivers() !== [] || function_exists('mail') || function_exists('proc_open') || function_exists('stream_socket_client'))
    throw new RuntimeException('Offline safety profile failed');
$a = new ReflectionMethod(Mailer::class, 'send');
$b = new ReflectionMethod(PlainTextMailer::class, 'send');
$results = [(string)$a->getReturnType(), (string)$b->getReturnType()];
putenv('EQUIPIFY_MAIL_TRANSPORT=file');
$results[] = PlainTextMailer::send('recipient@example.test', 'Synthetic compatibility test', "Line one\\n<script>literal</script> & cafe");
$results[] = PlainTextMailer::send('recipient@example.test', 'Blank', '  ');
$results[] = PlainTextMailer::send('recipient@example.test', 'Invalid', "\\xff");
$results[] = PlainTextMailer::send("bad\\r\\nBcc: other@example.test", 'Bad recipient', 'Text');
putenv('EQUIPIFY_MAIL_TRANSPORT=sendmail');
putenv('EQUIPIFY_MAIL_FALLBACK=none');
$results[] = PlainTextMailer::send('recipient@example.test', 'Disabled transport', 'Text');
putenv('EQUIPIFY_MAIL_FALLBACK=file');
$results[] = PlainTextMailer::send('recipient@example.test', 'Disk fallback', 'Text');
putenv('EQUIPIFY_MAIL_TRANSPORT=file');
putenv('EQUIPIFY_MAIL_DIRECTORY=' . (new ReflectionClass(Mailer::class))->getFileName());
$results[] = PlainTextMailer::send('recipient@example.test', 'Disk failure', 'Text');
echo json_encode($results);
""")
    check(json.loads(result.stdout) == ["bool", "bool", True, False, False, False, False, True, False],
          "Mailer include order, adapter and transport controls " + str(order))
messages = list((ARTIFACTS / "mail").glob("*.eml"))
check(len(messages) == 4, "Only successful synthetic sends produce disk files")
import quopri
for path in messages:
    raw = path.read_bytes()
    body = quopri.decodestring(raw.split(b"\r\n\r\n", 1)[1]).decode()
    check(b"Content-Type: text/html; charset=UTF-8" in raw, "Controlled MIME format")
    check("<script>" not in body, "Plain-text content never becomes executable HTML")
check(any("&lt;script&gt;literal&lt;/script&gt; &amp; cafe" in quopri.decodestring(p.read_bytes()).decode() for p in messages),
      "Literal message content preserved")
check(any("Line one<br>" in quopri.decodestring(p.read_bytes()).decode() for p in messages),
      "Plain-text line breaks preserved in HTML")

# Execute the real entry point with isolated sessions and no database extension.
# Unresolved dependencies still fail generically. Once Stage 6 resolves the final
# backend conflict, verify unauthenticated routing without requiring a PDO driver.
for https, secure in [(None, False), ("", False), ("off", False), ("OFF", False), ("on", True)]:
    for method, content_type, status in [("GET", "", 500 if blocked else 401), ("POST", "text/plain", 415),
                                          ("POST", "application/json", 500 if blocked else 405)]:
        server = {"REQUEST_METHOD": method, "CONTENT_TYPE": content_type,
                  "SCRIPT_NAME": "/backend/api/index.php", "REQUEST_URI": "/backend/api/auth/me"}
        if https is not None:
            server["HTTPS"] = https
        encoded = base64.b64encode(json.dumps(server).encode()).decode()
        result = run_php(f"""
$_SERVER = json_decode(base64_decode('{encoded}'), true);
register_shutdown_function(function () {{
    file_put_contents('php://stderr', '\nSTAGE1_META:' . json_encode(['status'=>http_response_code(), 'cookies'=>session_get_cookie_params()]));
}});
require {php_path(ROOT / 'backend/api/index.php')};
""")
        meta = json.loads(result.stderr.split("STAGE1_META:")[-1])
        check(meta["status"] == status, "Bootstrap status " + str((https, method, content_type)))
        expected = {415: "Content-Type must be application/json.", 500: "Something went wrong. Please try again.",
                    401: "Please log in to continue.", 405: "Method not allowed."}[status]
        check(json.loads(result.stdout) == {"success": False, "error": expected}, "Generic JSON; no dependency/path disclosure")
        cookie = meta["cookies"]
        check(cookie["secure"] == secure and cookie["httponly"] and cookie["samesite"] == "Lax"
              and cookie["path"] == "/" and cookie["lifetime"] == 0, "Session cookie policy preserved")

report = {"checks": checks, "routes": len(routes), "deferred_requests": len(deferred),
          "blocked_backend_conflicts": blocked, "artifacts": str(ARTIFACTS),
          "application_acceptance": "BLOCKED: unresolved backend PHP conflicts" if blocked else "Offline bootstrap checks pass; application acceptance requires separate database/HTTP tests"}
(ARTIFACTS / "results.json").write_text(json.dumps(report, indent=2), encoding="utf-8")
print(json.dumps(report, indent=2))
