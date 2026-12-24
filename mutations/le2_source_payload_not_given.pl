# instance_form_save(): the engine is not told what the source of a new instance has stored.
s/get_validator\(\$origin \?\? \$this->stored_payload\(\)\)/get_validator(\$this->stored_payload())/;
