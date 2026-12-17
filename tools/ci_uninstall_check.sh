#!/usr/bin/env bash
# CI only: uninstalls the plugin from a throwaway GLPI database and checks that nothing is left behind, then
# reinstalls it. Expects GLPI_DIR and the DB_* variables set by .github/workflows/ci.yml.
set -euo pipefail

mysql_q() { MYSQL_PWD="$DB_PASS" mysql -h "$DB_HOST" -u "$DB_USER" -N "$DB_NAME" -e "$1"; }
console() { php "$GLPI_DIR/bin/console" "$@" --no-interaction; }
expect_zero() {
  local what="$1" sql="$2" n
  n="$(mysql_q "$sql")"
  if [[ "$n" != "0" ]]; then echo "FAIL: $what left $n row(s) after uninstall"; exit 1; fi
  echo "ok: $what"
}

ITEMTYPES="'GlpiPlugin\\\\Erm\\\\Risk','GlpiPlugin\\\\Erm\\\\Category','GlpiPlugin\\\\Erm\\\\Action','GlpiPlugin\\\\Erm\\\\Event','GlpiPlugin\\\\Erm\\\\AiSystem','GlpiPlugin\\\\Erm\\\\Indicator','GlpiPlugin\\\\Erm\\\\AiAssessment','GlpiPlugin\\\\Erm\\\\Review','GlpiPlugin\\\\Erm\\\\Concern'"

# Data the plugin tables do not own: a note and a document link on a risk, and a log line.
mysql_q "INSERT INTO glpi_notepads (itemtype, items_id, content, date_creation, date_mod) VALUES ('GlpiPlugin\\\\Erm\\\\Risk', 1, 'note', NOW(), NOW())"
mysql_q "INSERT INTO glpi_documents (name, entities_id) VALUES ('ci-doc', 0)"
mysql_q "INSERT INTO glpi_documents_items (documents_id, items_id, itemtype, date_creation) SELECT MAX(id), 1, 'GlpiPlugin\\\\Erm\\\\Risk', NOW() FROM glpi_documents"
mysql_q "INSERT INTO glpi_logs (itemtype, items_id, date_mod, id_search_option, linked_action) VALUES ('GlpiPlugin\\\\Erm\\\\Risk', 1, NOW(), 0, 0)"

mysql_q "INSERT INTO glpi_plugin_erm_actions_items (plugin_erm_actions_id, itemtype, items_id) VALUES (1, 'Ticket', 1)"
mysql_q "INSERT INTO glpi_plugin_erm_settings (name, value) VALUES ('api_acceptance', '1')"

console plugin:deactivate erm || true   # already inactive is fine
console plugin:uninstall erm

expect_zero "plugin tables"        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DB_NAME' AND table_name LIKE 'glpi\\_plugin\\_erm\\_%'"
expect_zero "history"              "SELECT COUNT(*) FROM glpi_logs WHERE itemtype IN ($ITEMTYPES)"
expect_zero "notes"                "SELECT COUNT(*) FROM glpi_notepads WHERE itemtype IN ($ITEMTYPES)"
expect_zero "document links"       "SELECT COUNT(*) FROM glpi_documents_items WHERE itemtype IN ($ITEMTYPES)"
expect_zero "display preferences"  "SELECT COUNT(*) FROM glpi_displaypreferences WHERE itemtype IN ($ITEMTYPES)"
expect_zero "profile rights"       "SELECT COUNT(*) FROM glpi_profilerights WHERE name LIKE 'plugin\\_erm%'"
expect_zero "notifications"        "SELECT COUNT(*) FROM glpi_notifications WHERE itemtype LIKE 'GlpiPlugin_Erm_%'"
expect_zero "cron tasks"           "SELECT COUNT(*) FROM glpi_crontasks WHERE itemtype LIKE 'GlpiPlugin_Erm_%'"

# The role profiles are kept on purpose (they may have users)
kept="$(mysql_q "SELECT COUNT(*) FROM glpi_profiles WHERE comment LIKE '%[erm:%'")"
if [[ "$kept" != "6" ]]; then echo "FAIL: expected the 6 role profiles to be kept, found $kept"; exit 1; fi
echo "ok: role profiles kept"

console plugin:install erm
console plugin:activate erm
expect_zero "API setting back to off" "SELECT COUNT(*) FROM glpi_plugin_erm_settings"
echo "reinstalled"
