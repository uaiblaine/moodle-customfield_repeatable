# Decide the rule as for a new instance.
s/\$instanceid = is_scalar\(\$data\[\x27id\x27\] \?\? null\) \? \(int\)\$data\[\x27id\x27\] : 0;/\$instanceid = 0;/;
