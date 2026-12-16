# Entities produced when formatstringstriptags is off are not decoded back to plain text.
s~html_entity_decode\(strip_tags\(\$formatted\), ENT_QUOTES \| ENT_HTML5, 'UTF-8'\)~strip_tags(\$formatted)~s;
