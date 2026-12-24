# Display as if every viewer read every dictionary.
s/(null,\n\s*null,\n\s*fn\(string \$domain\): bool => )\$this->can_read_domain\(\$domain\)/$1true/;
