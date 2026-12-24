# Take a loaded object for a copy whatever value it carries now.
s/if \(\$value === null \|\| \$datanew->\{\$elementname\} !== \$value\)/if (\$value === null)/;
