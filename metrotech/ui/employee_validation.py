"""Surface model validation safely after Horilla save() rejects a write.

Both forms may pass ModelForm validation while Employee.save() or
EmployeeWorkInformation.save() raises ValidationError. Keep messages attached
to submitted forms instead of dropping all details.
"""
import logging

from django.core.exceptions import NON_FIELD_ERRORS

logger = logging.getLogger(__name__)


def attach_save_validation_errors(error, identity_form, assignment_form, *, operation):
    """Expose allowlisted field errors, with minimal metadata for hidden fields.

    Hidden model fields may contain PII and must not echo raw DB error values.
    Logs contain only field names, never submitted values or exception messages.
    """
    if hasattr(error, "message_dict"):
        messages_by_field = error.message_dict
    else:
        messages_by_field = {NON_FIELD_ERRORS: list(error.messages)}

    hidden_fields = []
    for field, messages in messages_by_field.items():
        if field in identity_form.fields:
            identity_form.add_error(field, messages)
        elif field in assignment_form.fields:
            assignment_form.add_error(field, messages)
        elif field == NON_FIELD_ERRORS:
            # Model-provided non-field errors can contain unique values.
            # For now, prefer the generic error; detailed diagnostics rely
            # on the field names printed server-side.
            identity_form.add_error(None, "Employee details failed a model-level validation check.")
        else:
            hidden_fields.append(field)

    if hidden_fields:
        logger.warning(
            "Metrotech employee %s validation rejected by Horilla; internal fields=%s",
            operation, sorted(hidden_fields),
        )
        identity_form.add_error(
            None,
            "Horilla rejected an internal field: "
            + ", ".join(sorted(hidden_fields))
            + ". Please contact the system administrator.",
        )
