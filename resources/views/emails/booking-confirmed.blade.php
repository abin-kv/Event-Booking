<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Confirmed</title>
</head>
<body style="font-family: sans-serif; line-height: 1.6; color: #1f2937;">
    <h2>Your Event Tickets Are Confirmed!</h2>
    <p>Hi {{ $booking->user->name }},</p>
    <p>Your booking has been confirmed. Here are your ticket details:</p>
    <ul>
        <li><strong>Booking Reference:</strong> {{ $booking->reference }}</li>
        <li><strong>Event:</strong> {{ $booking->event->title }}</li>
        <li><strong>Venue:</strong> {{ $booking->event->venue }}</li>
        <li><strong>Event Date:</strong> {{ $booking->event->date->toDayDateTimeString() }}</li>
        <li><strong>Seats Booked:</strong> {{ $booking->seats }}</li>
        <li><strong>Total Paid:</strong> {{ $booking->total_amount }}</li>
        <li><strong>Payment Reference:</strong> {{ $booking->payment_reference }}</li>
    </ul>
    <p>Thank you for booking with us.</p>
</body>
</html>
