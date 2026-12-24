# Summarise as if every viewer read every dictionary.
s/(summary::html\(\$this->get_schema\(\), \(string\)\$value, fn\(string \$domain\): bool => )\$this->can_read_domain\(\$domain\)/$1true/;
