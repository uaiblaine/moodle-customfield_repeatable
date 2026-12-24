# Decide the rule of a form defined for no instance as for a new one, whatever id it posts.
s/\$instanceid = \(int\)\$data\[\x27id\x27\];/\$instanceid = 0;/;
