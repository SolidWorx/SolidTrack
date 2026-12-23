import { Controller } from '@hotwired/stimulus';

/**
 * Preselects the visitor's own timezone on a timezone <select>.
 *
 * The server cannot know it, so a new workspace would otherwise start in UTC. It only fills in the
 * value the server left at its default; a choice that is already made is never overwritten.
 */
export default class extends Controller<HTMLSelectElement> {
    connect(): void {
        this.preselect();
        // The select may be enhanced into a searchable list after this runs; set it there as well.
        this.element.addEventListener('autocomplete:connect', this.onEnhanced);
    }

    disconnect(): void {
        this.element.removeEventListener('autocomplete:connect', this.onEnhanced);
    }

    private readonly onEnhanced = (): void => {
        this.preselect();
    };

    private preselect(): void {
        const browser = Intl.DateTimeFormat().resolvedOptions().timeZone;
        const select = this.element;

        if (!browser || select.value !== 'UTC' || select.dataset.timezoneTouched === '1') {
            return;
        }
        if (!Array.from(select.options).some((option) => option.value === browser)) {
            return;
        }

        select.value = browser;
        const enhanced = (select as HTMLSelectElement & { tomselect?: { setValue(value: string): void } }).tomselect;
        enhanced?.setValue(browser);
        select.dataset.timezoneTouched = '1';
    }
}
