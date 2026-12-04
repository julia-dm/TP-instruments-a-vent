#!/bin/bash
# Prépare la base de test PHPUnit : crée `<base>_test` et accorde à l'utilisateur
# applicatif les droits sur le motif `<base>\_test%` (couvre aussi ParaTest : app_test1, ...).
# Exécuté automatiquement par l'image MariaDB à la PREMIÈRE initialisation du volume ;
# sur un volume existant, le lancer à la main (voir README).
set -euo pipefail

DB="${MARIADB_DATABASE:-app}"
USER_NAME="${MARIADB_USER:-app}"
ROOT_PWD="${MARIADB_ROOT_PASSWORD:-root}"
# Échappe le « _ » du motif de GRANT pour qu'il ne soit pas un joker.
ESC_DB="${DB//_/\\_}"
PATTERN="${ESC_DB}\\_test%"

mariadb -uroot -p"${ROOT_PWD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB}_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${PATTERN}\`.* TO '${USER_NAME}'@'%';
FLUSH PRIVILEGES;
SQL
