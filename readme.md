# MailRecord

**MailRecord** is a WordPress plugin that records form submissions and outgoing email activity in one place. It helps administrators review submissions, monitor email status, investigate failed email attempts, and export records.

## Features

- **Form Submission Tracking:** Records submissions from supported form plugins.
- **Email Activity Logging:** Tracks outgoing emails sent through the WordPress email system.
- **Email Status Monitoring:** Records email processing status and available error details.
- **Admin Dashboard:** Displays submission and email activity statistics.
- **Submission Management:** View and review recorded form submissions.
- **Failed Email Tracking:** Review unsuccessful email attempts.
- **CSV Export:** Export supported submission and email records.
- **Form Integrations:** Supports Contact Form 7 and MetForm.
- **Privacy Controls:** Excludes selected sensitive fields from stored submission data.
- **Data Retention:** Supports cleanup of older records.
- **WordPress Privacy Tools:** Supports personal data export and erasure requests.

## Requirements

- WordPress 6.5 or higher
- PHP 7.4 or higher
- WordPress administrator access

## Installation

1. Upload the `mailrecord` folder to `/wp-content/plugins/`.
2. Log in to your WordPress dashboard.
3. Go to **Plugins → Installed Plugins**.
4. Find **MailRecord** and click **Activate**.

## How to Use

1. Open **MailRecord** from the WordPress admin menu.
2. Use the Dashboard to review activity statistics.
3. Open **Submissions** to review recorded form entries.
4. Open **Email Logs** to review outgoing email activity.
5. Check **Failed Emails** to investigate unsuccessful attempts.
6. Use **Integrations** to manage supported form integrations.
7. Visit **Settings** to configure available privacy and retention options.

## Supported Integrations

- Contact Form 7
- MetForm

## Email Monitoring

MailRecord records outgoing email activity through WordPress email hooks. Available log details may include:

- Sender and recipient information
- Email subject
- Processing status
- Error details, when available
- Related submission information, when available
- Timestamp

**Note:** A successful status means WordPress reported that the email was processed successfully. It does not confirm delivery to the recipient's inbox.

## Privacy and Data Management

- Supports exclusions for sensitive submission fields.
- Provides configurable data-retention settings.
- Includes WordPress personal data export and erasure integration.
- Supports cleanup of older stored records.

Review your configuration and applicable privacy requirements before storing personal information.

## Export

MailRecord supports CSV exports for available form submission and email log records.

## Security

- Restricts administrative functionality using WordPress capability checks.
- Uses WordPress security and validation mechanisms.
- Protects administrative actions with nonce verification.
- Includes direct-access protections for plugin PHP files.

## Plugin Information

- **Plugin Name:** MailRecord
- **Text Domain:** mailrecord
- **License:** GPL-2.0-or-later

## Disclaimer

MailRecord is an activity logging and monitoring plugin. Email processing success does not guarantee inbox delivery. Administrators are responsible for configuring appropriate privacy, access, and data-retention settings.
