# instance_form_validation(): the engine is not told what the instance has stored, and the uniqueness check compares another value.
s/get_validator\(\$this->stored_payload\(\)\)->for_storage\(\$payload\)/get_validator('')->for_storage(\$payload)/;
