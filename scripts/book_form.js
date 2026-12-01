// Fills the book form from Google Books. The librarian checks it before saving.
const lookupButton = document.getElementById('lookup');
const lookupNote = document.getElementById('lookup_note');
const bookForm = lookupButton.form;

async function lookUp() {
    lookupButton.disabled = true;
    lookupNote.textContent = 'Looking it up...';

    const data = new FormData();
    data.set('csrf_token', bookForm.elements.csrf_token.value);
    data.set('isbn', bookForm.elements.isbn.value);

    try {
        const response = await fetch(lookupButton.dataset.url, { method: 'POST', body: data });
        const answer = await response.json();

        if (answer.book) {
            // Only fills what Google knows, so nothing typed is emptied.
            Object.entries(answer.book).forEach(([name, value]) => {
                if (value !== '') {
                    bookForm.elements[name].value = value;
                }
            });
            lookupNote.textContent = 'Filled in. Please check it, then save.';
        } else {
            lookupNote.textContent = answer.error ?? 'Something went wrong. Type the book in by hand.';
        }
    } catch {
        lookupNote.textContent = 'The server did not answer. Type the book in by hand.';
    }

    lookupButton.disabled = false;
}

lookupButton.addEventListener('click', lookUp);

// A scanner types the ISBN and presses Enter. That should look it up, not save the form.
bookForm.elements.isbn.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        lookUp();
    }
});
