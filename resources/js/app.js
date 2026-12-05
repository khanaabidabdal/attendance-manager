import './bootstrap';
import 'bootstrap';

const dropzone = document.querySelector('#dropzone');
const input = document.querySelector('#xml_files');
if (dropzone && input) {
    ['dragenter','dragover'].forEach(type => dropzone.addEventListener(type, event => {
        event.preventDefault();
        dropzone.classList.add('dragover');
    }));
    ['dragleave','drop'].forEach(type => dropzone.addEventListener(type, event => {
        event.preventDefault();
        dropzone.classList.remove('dragover');
    }));
    dropzone.addEventListener('drop', event => {
        input.files = event.dataTransfer.files;
        document.querySelector('#selected_files').textContent =
            Array.from(input.files).map(file => file.name).join(', ');
    });
    input.addEventListener('change', () => {
        document.querySelector('#selected_files').textContent =
            Array.from(input.files).map(file => file.name).join(', ');
    });
}

const mode = document.querySelector('#mode');
const dateInput = document.querySelector('input[name="date"]');
const singleField = document.querySelector('#single-date-field');
const rangeFields = document.querySelector('#range-date-fields');
const updateDateFields = () => {
    if (!mode) return;
    singleField?.classList.toggle('d-none', mode.value !== 'single');
    rangeFields?.classList.toggle('d-none', mode.value !== 'range');
};
mode?.addEventListener('change', updateDateFields);
updateDateFields();

const localIso = date => [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
].join('-');
document.querySelectorAll('[data-quick]').forEach(button => button.addEventListener('click', () => {
    const today = new Date();
    let start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    let end = new Date(start);
    const kind = button.dataset.quick;
    if (kind === 'yesterday') start.setDate(start.getDate() - 1), end = new Date(start);
    if (kind === '7') start.setDate(start.getDate() - 6);
    if (kind === '30') start.setDate(start.getDate() - 29);
    if (kind === 'current-month') start = new Date(today.getFullYear(), today.getMonth(), 1);
    if (kind === 'previous-month') {
        start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
        end = new Date(today.getFullYear(), today.getMonth(), 0);
    }

    if (kind === 'available') {
        const dates = (button.dataset.dates || '').split(',').filter(Boolean).sort();
        if (!dates.length) return;
        mode.value = 'range';
        document.querySelector('input[name="start"]').value = dates[0];
        document.querySelector('input[name="end"]').value = dates[dates.length - 1];
    } else if (kind === 'today' || kind === 'yesterday') {
        mode.value = 'single';
        dateInput.value = localIso(start);
    } else {
        mode.value = 'range';
        document.querySelector('input[name="start"]').value = localIso(start);
        document.querySelector('input[name="end"]').value = localIso(end);
    }
    updateDateFields();
}));

