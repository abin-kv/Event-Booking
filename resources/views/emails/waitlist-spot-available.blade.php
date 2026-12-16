<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Seats Available</title>
</head>
<body style="font-family: sans-serif; line-height: 1.6; color: #1f2937;">
    <h2>Good News — Seats Are Now Available!</h2>
    <p>Hi {{ $entry->user->name }},</p>
    <p>Spots have opened up for an event on your waitlist:</p>
    <ul>
        <li><strong>Event:</strong> {{ $entry->event->title }}</li>
        <li><strong>Venue:</strong> {{ $entry->event->venue }}</li>
        <li><strong>Event Date:</strong> {{ $entry->event->date->toDayDateTimeString() }}</li>
        <li><strong>Seats Requested:</strong> {{ $entry->seats_requested }}</li>
        <li><strong>Price per Seat:</strong> {{ $entry->event->price }}</li>
    </ul>
    <p>Log in and complete your booking before remaining seats are claimed.</p>
</body>
</html>
