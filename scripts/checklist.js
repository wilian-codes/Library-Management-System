// Checklists (reshelving runs and shelf checks): counts the ticks, fills the bar, and ticks everything at once.
document.querySelectorAll('form[data-checklist]').forEach((form) => {
    const boxes = Array.from(form.querySelectorAll('.check-item input[type="checkbox"]'));
    const count = form.querySelector('[data-count]');
    const bar = form.querySelector('[data-progress]');

    const show = () => {
        const ticked = boxes.filter((box) => box.checked).length;
        count.textContent = String(ticked);
        bar.value = ticked;
    };

    form.addEventListener('change', show);
    form.querySelector('[data-tick-all]')?.addEventListener('click', () => {
        const isAll = boxes.every((box) => box.checked);
        boxes.forEach((box) => { box.checked = !isAll; });
        show();
    });
    show();
});
