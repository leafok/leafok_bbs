# Solr connection settings for scripts/export_xml_to_solr.sh.
#
# Copy this file to conf/solr.conf.sh and adjust it for your Solr instance.
# Keep the values in sync with conf/solr.conf.php, which the PHP search
# feature uses. conf/ stays out of version control.
#
# SOLR_URL is the base URL up to (but not including) the core name; the
# indexing endpoint used by the script is $SOLR_URL/$SOLR_CORE/update.

SOLR_URL="http://localhost:8983/solr"
SOLR_CORE="lbbs"
SOLR_USER="username"
SOLR_PASS="password"
