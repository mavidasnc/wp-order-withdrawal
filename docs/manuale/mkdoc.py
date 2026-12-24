"""Crea documento.html dal modello della skill mavida-pdf-report. Uso: python mkdoc.py <modello template.html>"""
import re, sys
from pathlib import Path

here = Path(__file__).parent
tpl = Path(sys.argv[1]).read_text(encoding="utf-8")
version = re.search(r"^ \* Version: +([\d.]+)", (here / "../../wp-order-withdrawal.php").read_text(encoding="utf-8"), re.M)[1]
body = (here / "contenuto.html").read_text(encoding="utf-8").replace("{{VERSIONE}}", version)

head = tpl[: tpl.index("<body>")]
for name, value in {"accent": "#3a3aa8", "accent-soft": "#ececf8", "accent-light": "#a9adff", "ink": "#212060",
                    "font-head": "'Segoe UI', Arial, sans-serif", "font-body": "'Segoe UI', Arial, sans-serif"}.items():
    head = re.sub(rf"--{name}:[^;]+;", f"--{name}: {value};", head, count=1)
head = re.sub(r'<link href="https://fonts[^>]+>', "", head).replace("{{TITOLO}}", "Manuale Recessi")
end = tpl[tpl.index('<div id="tpl">'):]
end = re.sub(r'<img src="\{\{CLIENT_LOGO\}\}"[^>]*>', '<span style="font-size:11pt;font-weight:bold;color:#212060">WP Order Withdrawal</span>', end)
end = re.sub(r"\{\{(?!ACCENT_HEX|MAVIDA_LOGO)[^}]+\}\}", "Manuale per il negozio", end)
(here / "documento.html").write_text(head + "<body>\n" + body + "\n" + end, encoding="utf-8", newline="\n")
print("versione", version)
