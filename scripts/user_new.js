// Shows only the fields of the chosen account type.
const typeSelect = document.getElementById('member_type');

function showFields() {
    document.querySelectorAll('[data-for]').forEach((group) => {
        const hidden = group.dataset.for !== typeSelect.value;
        group.hidden = hidden;
        // Disabled fields are not sent, and "required" does not block the form.
        group.querySelectorAll('input').forEach((input) => { input.disabled = hidden; });
    });
}

typeSelect.addEventListener('change', showFields);
showFields();
