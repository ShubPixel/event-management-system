<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
render_header('Privacy Policy');
?>
<article class="container narrow section">
    <header class="page-head">
        <span class="eyebrow">Event Management System</span>
        <h1>Privacy Policy</h1>
        <p>Last updated December 21, 2026</p>
    </header>
    <h2>Account and event information</h2>
    <p>We store your name, roll number, college, email address, password hash and account role, plus any phone number or photo you provide. We use these details to manage access, display profiles and help you recover your account.</p>
    <p>We use your interests to recommend events. When you register, we record your attendee name, registration status, pass details and check-in. We store ratings and feedback you submit to help organizers review events.</p>

    <h2>Sign in with Google</h2>
    <p>If Google provides a profile picture and you have not chosen a photo, we save a copy as your account photo. Use the camera icon in Profile to replace it or choose Remove photo to stop automatic imports. Changing your Google picture does not change the saved copy.</p>
    <p>If you choose Google sign-in, we use your verified email address and, where applicable, Workspace domain to match an existing account. On your first visit through User login or registration, we create an attendee account if none exists and prefill your name when Google provides it. Your name, roll number, college and email are required to complete setup. We do not request access to your Gmail messages or contacts.</p>
    <p>The app uses the Google access token during sign-in and does not save it to your profile. Your registered email remains part of your account. You can remove access in <a class="text-link" href="https://myaccount.google.com/connections">Google Account connections</a>. This does not delete your event account or registration records.</p>

    <h2>Who can see your information</h2>
    <p>Only you and signed-in administrators can view your profile photo. You can remove it in Profile. Earlier versions displayed member photos on the homepage and organizer names and photos on event pages. Copies saved by visitors may still exist.</p>
    <p>Administrators can view account details, registrations, attendance and feedback, and export attendance reports. Public pages show event information, cover images and summary statistics.</p>
    <p>This site is hosted in the environment chosen by its operator, and application records are stored in the operator&rsquo;s own database. If email recovery or confirmations are enabled, the configured email provider processes your email address and message content to deliver the message. When your browser loads web fonts from Google Fonts, Google receives connection information such as your IP address.</p>

    <h2>Account restrictions</h2>
    <p>Administrators can set a start and end time for a temporary ban. We store the latest interval with your account to restrict sign-in and event check-in. Restrictions expire automatically. The interval is removed when an administrator lifts the ban or deletes your account.</p>
    <h2>Sessions and retention</h2>
    <p>We count failed password attempts per account to limit repeated sign-in attempts. After ten failures, password sign-in pauses until the five-minute window ends. A successful password sign-in or reset clears the counter.</p>
    <p>We use a session cookie to keep you signed in and protect form submissions. Password reset codes expire after ten minutes. We store a hash of the code for verification. Account and event records remain in the database until removed. Copies may remain in previously exported reports or browser caches.</p>

    <h2>Your choices and privacy requests</h2>
    <p>You can edit your personal details or remove your photo in Profile. For access, corrections, account deletion or questions about how your data is used, contact the administrator at the college or organization that manages your events. Include your roll number and the request, but never send a password or verification code.</p>
</article>
<?php render_footer(); ?>
