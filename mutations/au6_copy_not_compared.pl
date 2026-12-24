# Trust the loaded value without reading the record.
s/return \$value === \$this->editing_value\(\$stored\) \? \$stored : null;/return \$stored;/;
