export type Meeting = {
  title: string;
  start: string;
  end: string;
  allDay: boolean;
  location: string | null;
  joinUrl: string | null;
  provider: string | null;
  url: string | null;
};

export function isRunning(meeting: Meeting): boolean {
  const now = dayjs();

  // All-day end dates are exclusive, and parsed as local midnight.
  return !now.isBefore(dayjs(meeting.start)) && now.isBefore(dayjs(meeting.end));
}

export function hasEnded(meeting: Meeting): boolean {
  return !dayjs().isBefore(dayjs(meeting.end));
}

/** The time in the viewer's own time zone and language. */
export function formatWhen(meeting: Meeting): string {
  const start = dayjs(meeting.start);
  const end = dayjs(meeting.end);
  const day = 'ddd, D MMM';

  if (meeting.allDay) {
    const last = end.subtract(1, 'day');

    return last.isAfter(start, 'day') ? `${start.format(day)} – ${last.format(day)}` : start.format(day);
  }

  if (start.isSame(end, 'day')) {
    return `${start.format(day)} · ${start.format('LT')} – ${end.format('LT')}`;
  }

  return `${start.format(day)} ${start.format('LT')} – ${end.format(day)} ${end.format('LT')}`;
}
