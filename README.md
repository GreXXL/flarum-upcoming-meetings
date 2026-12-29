# Upcoming Meetings Widget

A widget for [FoF Forum Widgets](https://github.com/FriendsOfFlarum/forum-widgets-core) (Flarum 2) that lists the next
meetings from a public calendar, with a button to join the call.

- Works with any iCalendar (`.ics` / `webcal://`) address: Google Calendar, iCloud, Outlook / Microsoft 365.
- Handles recurring events, time zones and all-day events. Times are shown in the viewer's time zone.
- Join buttons for Microsoft Teams, Google Meet, Zoom, Webex, Jitsi, Whereby, GoTo, Skype, Discord, FaceTime and BigBlueButton.

## Install

The package is not on Packagist yet, so add the GitHub repository first. Run this in your forum's root:

```bash
composer config repositories.upcoming-meetings vcs https://github.com/GreXXL/flarum-upcoming-meetings
composer require grexxl/upcoming-meetings:@dev
```

Then enable **FoF Widgets Core** and **Upcoming Meetings Widget** in the admin area, paste the calendar address,
save, and use **Test calendar feed**. Move the widget in the FoF Widgets Core layout editor.

## Where to find the calendar address

Menu names can change; look for the iCal / ICS address, not the web page address.

- **Google Calendar:** calendar settings → *Integrate calendar* → *Public address in iCal format* (the calendar must be public).
- **iCloud:** share the calendar → *Public Calendar* → copy the `webcal://` link.
- **Outlook / Microsoft 365:** Settings → Calendar → *Shared calendars* → *Publish a calendar* → copy the **ICS** link.
  Choose *Can view all details*, or the join links are not included.

The join link must be in the event's location, description, URL or conference field.

## Who sees what

- Access is a normal Flarum permission: **View the upcoming meetings widget and its join links** (in the admin area
  under *Permissions*, or on the extension's *Permissions* tab).
- Members have it by default. To limit it, click the permission and pick one or more groups instead of *Members*.
  Admins always have it.
- Guests only see the widget if you choose *Everyone*. Anyone who can see it can join with its links.
- The calendar address stays on the server.
- Events marked private or confidential and cancelled events are not listed.
- Event descriptions and attendees are never sent to the browser. Titles and locations are.

## Limits

- One calendar per forum.
- The feed must be reachable over `https` on port 443, on a public address, without a proxy, and be at most 5 MB.
- The list is cached (15 minutes by default), so calendar changes appear with a delay. Google may also delay updating its
  public feed.
