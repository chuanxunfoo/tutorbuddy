import pathlib
import pymysql

OUT = pathlib.Path(r"C:\Users\chuan\OneDrive\Desktop\tutorbuddy\sql\schema_bootstrap.sql")

c = pymysql.connect(
    host="turntable.proxy.rlwy.net",
    port=54161,
    user="root",
    password="VukgFneNpRrNxgckWaBLFbISReQXlvtc",
    database="railway",
    connect_timeout=30,
)
cur = c.cursor()
cur.execute("SHOW TABLES")
tables = [r[0] for r in cur.fetchall()]
parts = [
    "SET NAMES utf8mb4;",
    "SET FOREIGN_KEY_CHECKS=0;",
]
for t in tables:
    cur.execute(f"SHOW CREATE TABLE `{t}`")
    row = cur.fetchone()
    create_sql = row[1].replace("CREATE TABLE ", "CREATE TABLE IF NOT EXISTS ", 1)
    parts.append(create_sql + ";")

parts.append(
    """
INSERT INTO users (full_name, gender, email, phone, program, semester, role, password, is_approved)
SELECT 'TutorBuddy Admin', 'Other', 'tutorbuddy@admin', '-', 'Admin', '0', 'admin',
       'f311c275ad86f2570fae6a2dff55ade5', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE role = 'admin' LIMIT 1);
"""
)
parts.append("SET FOREIGN_KEY_CHECKS=1;")
OUT.write_text("\n\n".join(parts), encoding="utf-8")
print("WROTE", OUT, "tables", len(tables))
for t in tables:
    print("-", t)
c.close()
