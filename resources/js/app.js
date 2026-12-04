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
const startInput = document.querySelector('#range_start');
const dateInput = document.querySelector('input[name="date"]');
dateInput?.addEventListener('change', () => {
    const rangeStart = document.querySelector('#range_start');
    if (rangeStart) rangeStart.value = dateInput.value;
});
document.querySelectorAll('[data-quick]').forEach(button => button.addEventListener('click', () => {
    const today = new Date();
    const iso = date => date.toISOString().slice(0, 10);
    let start = new Date(today);
    let end = new Date(today);
    const kind = button.dataset.quick;
    if (kind === 'yesterday') start.setDate(start.getDate() - 1), end = new Date(start);
    if (kind === '7') start.setDate(start.getDate() - 6);
    if (kind === '30') start.setDate(start.getDate() - 29);
    mode.value = kind === 'today' || kind === 'yesterday' ? 'single' : 'range';
    dateInput.value = kind === 'today' ? iso(today) : kind === 'yesterday' ? iso(start) : '';
    startInput.value = iso(start);
    const endInput = document.querySelector('input[name="end"]');
    endInput.value = iso(end);
}));

