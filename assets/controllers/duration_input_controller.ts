import { Controller } from '@hotwired/stimulus';
import { formatDuration, parseDuration } from '../lib/duration_parser';

// Instant feedback on a duration typed by hand ("1:30", "1.5", "1h 30m", "90m"): shows how it
// reads as h:mm, or marks the field invalid. The server parses the value again and decides.
//
//   <div data-controller="duration-input" data-duration-input-invalid-message-value="…">
//       <input data-duration-input-target="input" data-action="duration-input#read">
//       <small data-duration-input-target="preview"></small>
//   </div>
export default class extends Controller<HTMLElement> {
    static targets = ['input', 'preview'];

    static values = {
        invalidMessage: { type: String, default: 'Enter a length of time, for example 1:30 or 1h 30m.' },
    };

    declare readonly inputTarget: HTMLInputElement;
    declare readonly hasPreviewTarget: boolean;
    declare readonly previewTarget: HTMLElement;
    declare readonly invalidMessageValue: string;

    connect(): void {
        this.read();
    }

    read(): void {
        const text = this.inputTarget.value;
        const seconds = parseDuration(text);
        const invalid = text.trim() !== '' && seconds === null;

        this.inputTarget.classList.toggle('is-invalid', invalid);
        this.inputTarget.setCustomValidity(invalid ? this.invalidMessageValue : '');
        this.inputTarget.dataset.seconds = seconds === null ? '' : String(seconds);

        if (this.hasPreviewTarget) {
            this.previewTarget.textContent = seconds === null ? '' : formatDuration(seconds);
        }
    }
}
