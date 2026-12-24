# Let a posted id replace the instance the form was defined for, whether or not the form has the element.
s/\$instanceid === 0 && \$formhasid && is_scalar/is_scalar/;
