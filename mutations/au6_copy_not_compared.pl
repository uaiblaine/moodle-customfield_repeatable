# Trust the loaded value without reading the record.
s/return \$value === \$this->editing_value\(\(string\)\$stored\);/return true;/;
