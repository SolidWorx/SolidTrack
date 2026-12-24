// Reads a length of time typed by hand ("1:30", "1.5", "1h 30m", "90m", "8") into whole seconds.
//
// The browser copy of App\Domain\Time\DurationParser, for instant feedback while typing. The
// server's parser decides; both are checked against tests/fixtures/duration-cases.json.

// A bare whole number up to this many is hours ("8" is 8 h); a larger one is minutes ("45" is
// 45 min). Kept in one place because the rule may still change.
export const BARE_HOURS_UP_TO = 9;

export const MAX_SECONDS = 86_400;

const MINUTE_UNIT = '(?:m|min|mins)';

const CLOCK = /^(\d{1,5}):(\d{1,2})(?::(\d{1,2}))?$/;
const DECIMAL = /^(\d{0,5})[.,](\d{1,6})\s*h?$/;
const BARE = /^\d{1,5}$/;
const HOURS = new RegExp(`^(\\d{1,5})\\s*h(?:\\s*(\\d{1,2})\\s*${MINUTE_UNIT}?)?$`);
const MINUTES = new RegExp(`^(\\d{1,5})\\s*${MINUTE_UNIT}$`);

// The seconds the text stands for, or null when it is not a length of time of at most a day.
export function parseDuration(input: string): number | null {
    const text = input.trim().toLowerCase();
    if (text === '') {
        return null;
    }

    const seconds = read(text);

    return seconds === null || seconds > MAX_SECONDS ? null : seconds;
}

function read(text: string): number | null {
    let m = CLOCK.exec(text);
    if (m) {
        const minutes = Number(m[2]);
        const seconds = Number(m[3] ?? 0);

        return minutes > 59 || seconds > 59 ? null : Number(m[1]) * 3600 + minutes * 60 + seconds;
    }

    m = DECIMAL.exec(text);
    if (m) {
        return Number(m[1] || 0) * 3600 + fractionOfHour(m[2]);
    }

    if (BARE.test(text)) {
        const number = Number(text);

        return number <= BARE_HOURS_UP_TO ? number * 3600 : number * 60;
    }

    m = HOURS.exec(text);
    if (m) {
        const minutes = Number(m[2] ?? 0);

        return minutes > 59 ? null : Number(m[1]) * 3600 + minutes * 60;
    }

    m = MINUTES.exec(text);

    return m ? Number(m[1]) * 60 : null;
}

// The decimal digits after the separator as seconds of an hour, rounded to the nearest second,
// the same way the server does it.
function fractionOfHour(digits: string): number {
    const scale = 10 ** digits.length;

    return Math.floor((Number(digits) * 3600 * 2 + scale) / (2 * scale));
}

// "1:30", the way SolidTrack's |duration filter shows a length of time.
export function formatDuration(seconds: number): string {
    const minutes = Math.floor(seconds / 60);

    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
}
