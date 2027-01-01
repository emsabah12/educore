const format = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

/** "2027-02-08" → "8 Feb 2027". */
export function shortDate(date: string): string {
    return format.format(new Date(`${date}T00:00:00Z`));
}

/** "8 Feb 2027 – 9 Mar 2027"; satu tanggal bila mulai = selesai. */
export function dateRange(start: string, end: string): string {
    return start === end
        ? shortDate(start)
        : `${shortDate(start)} – ${shortDate(end)}`;
}
