"""Refuse HTTP tests unless Compose owns the expected loopback port and fixture DB."""
import os
import re
import subprocess

def verified_base(service="central"):
    if service not in ("central", "web"):
        raise RuntimeError("Unexpected fixture service")
    port = os.environ.get("CBH_TEST_HTTP_PORT", "18080")
    if not re.fullmatch(r"(?:1808[012]|181[0-9]{2})", port):
        raise RuntimeError("Only dedicated loopback fixture ports are accepted")
    base = "http://127.0.0.1:" + port
    mapping = subprocess.check_output(
        ["docker", "compose", "port", service, "80"], text=True
    ).strip()
    if mapping != "127.0.0.1:" + port:
        raise RuntimeError(f"Unexpected Compose fixture mapping: {mapping!r}")
    config = subprocess.check_output(
        ["docker", "compose", "exec", "-T", "central", "php", "-r",
         "require '/var/www/html/core.php';"
         "if(cbh_cfg('db.name')!=='cbh_test'||cbh_cfg('db.host')!=='db'"
         "||cbh_cfg('db.user')!=='cbh_test'||cbh_cfg('wx.appsecret')!=='')exit(2);"
         "echo cbh_cfg('public_base_url');"], text=True
    ).strip()
    if config != base:
        raise RuntimeError("Compose fixture config does not match the loopback port")
    return base
