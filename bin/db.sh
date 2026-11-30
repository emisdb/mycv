#!/usr/bin/env bash
# Run SQL against the mycv MySQL container.
# Usage: bin/db.sh "SELECT * FROM users LIMIT 5;"   or   echo "SQL" | bin/db.sh
CONTAINER="${DB_CONTAINER:-mycv.db}"
if [ $# -gt 0 ]; then
  docker exec -i "$CONTAINER" mysql -uadmin -padmin mycv -t -e "$*" 2>&1 | grep -v 'Using a password'
else
  docker exec -i "$CONTAINER" mysql -uadmin -padmin mycv -t 2>&1 | grep -v 'Using a password'
fi
