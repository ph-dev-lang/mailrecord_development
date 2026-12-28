<?php
/**
 * MailRecord Admin Menu
 *
 * Registers MailRecord administration pages.
 *
 * @package MailRecord
 */

namespace MailRecord\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class AdminMenu
{

    /**
     * Register the admin menu system.
     *
     * @return void
     */
    public static function register()
    {

        $admin_menu = new self();

        add_action(
            'admin_menu',
            array($admin_menu, 'add_menu_pages')
        );
    }

    /**
     * Ensure the current user can access MailRecord administration.
     *
     * @return void
     */
    private function require_admin_access()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to access this page.', 'mailrecord'),
                '',
                array('response' => 403)
            );
        }
    }

    /**
     * Register all MailRecord admin pages.
     *
     * @return void
     */
    public function add_menu_pages()
    {

        add_menu_page(
            __('MailRecord', 'mailrecord'),
            __('MailRecord', 'mailrecord'),
            'manage_options',
            'mailrecord',
            array($this, 'render_dashboard'),
            'dashicons-email-alt',
            56
        );

        add_submenu_page(
            'mailrecord',
            __('Dashboard', 'mailrecord'),
            __('Dashboard', 'mailrecord'),
            'manage_options',
            'mailrecord',
            array($this, 'render_dashboard')
        );

        add_submenu_page(
            'mailrecord',
            __('All Submissions', 'mailrecord'),
            __('Submissions', 'mailrecord'),
            'manage_options',
            'mailrecord-submissions',
            array($this, 'render_submissions')
        );

        add_submenu_page(
            'mailrecord',
            __('Email Logs', 'mailrecord'),
            __('Email Logs', 'mailrecord'),
            'manage_options',
            'mailrecord-email-logs',
            array($this, 'render_email_logs')
        );

        add_submenu_page(
            'mailrecord',
            __('Failed Emails', 'mailrecord'),
            __('Failed Emails', 'mailrecord'),
            'manage_options',
            'mailrecord-failed-emails',
            array($this, 'render_failed_emails')
        );

        add_submenu_page(
            'mailrecord',
            __('Integrations', 'mailrecord'),
            __('Integrations', 'mailrecord'),
            'manage_options',
            'mailrecord-integrations',
            array($this, 'render_integrations')
        );

        add_submenu_page(
            'mailrecord',
            __('Settings', 'mailrecord'),
            __('Settings', 'mailrecord'),
            'manage_options',
            'mailrecord-settings',
            array($this, 'render_settings')
        );

        // Hidden individual submission detail page.
        add_submenu_page(
            null,
            __('Submission Details', 'mailrecord'),
            __('Submission Details', 'mailrecord'),
            'manage_options',
            'mailrecord-submission-detail',
            array($this, 'render_submission_detail')
        );
    }

    /**
     * Render the dashboard page.
     *
     * @return void
     */
    public function render_dashboard()
    {
        $this->require_admin_access();

        $allowed_periods = array('today', '7days', '30days', 'all');
        $period = isset($_GET['period']) && is_scalar($_GET['period'])
            ? sanitize_key(wp_unslash($_GET['period']))
            : 'all';

        if (!in_array($period, $allowed_periods, true)) {
            $period = 'all';
        }

        $controller = new DashboardController();
        $stats = $controller->get_stats($period);

        echo '<div class="wrap mailrecord-dashboard">';
        echo '<h1>' . esc_html__('MailRecord Dashboard', 'mailrecord') . '</h1>';
        echo '<p>' . esc_html__(
            'Overview of your form submissions and outgoing email activity.',
            'mailrecord'
        ) . '</p>';

        // Dashboard period filter.
        echo '<form class="mailrecord-dashboard-period-filter" method="get" action="' . esc_url(admin_url('admin.php')) . '">';
        echo '<input type="hidden" name="page" value="mailrecord">';
        echo '<label for="mailrecord-dashboard-period">' . esc_html__('Date range:', 'mailrecord') . '</label> ';
        echo '<select id="mailrecord-dashboard-period" name="period">';
        $period_options = array(
            'today' => __('Today', 'mailrecord'),
            '7days' => __('Last 7 days', 'mailrecord'),
            '30days' => __('Last 30 days', 'mailrecord'),
            'all' => __('All time', 'mailrecord'),
        );
        foreach ($period_options as $period_key => $period_label) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr($period_key),
                selected($period, $period_key, false),
                esc_html($period_label)
            );
        }
        echo '</select> ';
        submit_button(__('Apply', 'mailrecord'), 'secondary', '', false);
        echo '</form>';
        echo '<p class="description">' . esc_html__('Statistics below use the selected date range. Recent activity tables show the latest records regardless of the selected range.', 'mailrecord') . '</p>';

        if (is_wp_error($stats)) {
            echo '<div class="notice notice-error inline"><p>';
            echo esc_html($stats->get_error_message());
            echo '</p></div></div>';
            return;
        }

        $cards = array(
            array('key' => 'total_submissions', 'title' => __('Total Submissions', 'mailrecord'), 'description' => __('Recorded form submissions.', 'mailrecord'), 'url' => 'mailrecord-submissions'),
            array('key' => 'total_emails', 'title' => __('Total Emails', 'mailrecord'), 'description' => __('Recorded outgoing email attempts.', 'mailrecord'), 'url' => 'mailrecord-email-logs'),
            array('key' => 'successful_emails', 'title' => __('Successful Emails', 'mailrecord'), 'description' => __('Processed without a reported error. Inbox delivery is not confirmed.', 'mailrecord'), 'url' => 'mailrecord-email-logs'),
            array('key' => 'failed_emails', 'title' => __('Failed Emails', 'mailrecord'), 'description' => __('Email attempts reported as failed.', 'mailrecord'), 'url' => 'mailrecord-failed-emails'),
            array('key' => 'pending_emails', 'title' => __('Pending Emails', 'mailrecord'), 'description' => __('Email attempts awaiting an outcome.', 'mailrecord'), 'url' => 'mailrecord-email-logs'),
        );

        echo '<div class="mailrecord-dashboard-grid">';
        foreach ($cards as $card) {
            $value = isset($stats[$card['key']]) && is_numeric($stats[$card['key']]) ? max(0, (int) $stats[$card['key']]) : 0;
            $this->render_stat_card($card['title'], $value, $card['description'], $card['url']);
        }
        echo '</div>';

        // Render daily activity chart for the selected dashboard period.
        $activity = $controller->get_activity_data($period);
        if (!is_wp_error($activity)) {
            $this->render_activity_chart($activity);
        }

        $this->render_dashboard_quick_actions();
        $this->render_recent_submissions();
        $this->render_recent_failed_emails();

        echo '<p class="mailrecord-dashboard-refresh">';
        printf('%s %s', esc_html__('Last refreshed:', 'mailrecord'), esc_html(current_time('mysql')));
        echo '</p></div>';
    }

    /** Render a lightweight daily activity chart. */
    private function render_activity_chart($activity)
    {
        if (empty($activity['days']) || !is_array($activity['days'])) {
            return;
        }

        $max_value = 1;
        foreach ($activity['days'] as $day) {
            if (!is_array($day)) {
                continue;
            }
            $submissions = isset($day['submissions']) && is_numeric($day['submissions']) ? max(0, (int) $day['submissions']) : 0;
            $emails = isset($day['emails']) && is_numeric($day['emails']) ? max(0, (int) $day['emails']) : 0;
            $max_value = max($max_value, $submissions, $emails);
        }

        echo '<section class="mailrecord-dashboard-section mailrecord-activity-chart">';
        echo '<h2>' . esc_html__('Daily Activity', 'mailrecord') . '</h2>';
        if (!empty($activity['note'])) {
            echo '<p class="description">' . esc_html($activity['note']) . '</p>';
        }
        echo '<div class="mailrecord-chart-legend">';
        echo '<span><i class="mailrecord-chart-key mailrecord-chart-submissions"></i>' . esc_html__('Submissions', 'mailrecord') . '</span>';
        echo '<span><i class="mailrecord-chart-key mailrecord-chart-emails"></i>' . esc_html__('Email attempts', 'mailrecord') . '</span>';
        echo '</div><div class="mailrecord-chart-columns">';

        foreach ($activity['days'] as $day) {
            if (!is_array($day)) {
                continue;
            }
            $submission_count = isset($day['submissions']) && is_numeric($day['submissions']) ? max(0, (int) $day['submissions']) : 0;
            $email_count = isset($day['emails']) && is_numeric($day['emails']) ? max(0, (int) $day['emails']) : 0;
            $submission_height = $submission_count > 0 ? max(4, (int) round(($submission_count / $max_value) * 100)) : 0;
            $email_height = $email_count > 0 ? max(4, (int) round(($email_count / $max_value) * 100)) : 0;
            $label = isset($day['label']) && is_scalar($day['label']) ? (string) $day['label'] : '';

            echo '<div class="mailrecord-chart-day">';
            echo '<div class="mailrecord-chart-bars">';
            printf('<span class="mailrecord-chart-bar mailrecord-chart-submissions" style="height:%1$d%%" title="%2$s: %3$d"></span>', $submission_height, esc_attr__('Submissions', 'mailrecord'), $submission_count);
            printf('<span class="mailrecord-chart-bar mailrecord-chart-emails" style="height:%1$d%%" title="%2$s: %3$d"></span>', $email_height, esc_attr__('Email attempts', 'mailrecord'), $email_count);
            echo '</div>';
            printf('<span class="mailrecord-chart-counts">%1$d / %2$d</span>', $submission_count, $email_count);
            printf('<span class="mailrecord-chart-label">%s</span>', esc_html($label));
            echo '</div>';
        }

        echo '</div></section>';
    }

    /** Render dashboard quick links. */
    private function render_dashboard_quick_actions()
    {
        $actions = array(
            array('label' => __('View Submissions', 'mailrecord'), 'page' => 'mailrecord-submissions', 'icon' => 'dashicons-forms'),
            array('label' => __('View Email Logs', 'mailrecord'), 'page' => 'mailrecord-email-logs', 'icon' => 'dashicons-email'),
            array('label' => __('Review Failed Emails', 'mailrecord'), 'page' => 'mailrecord-failed-emails', 'icon' => 'dashicons-warning'),
            array('label' => __('Manage Settings', 'mailrecord'), 'page' => 'mailrecord-settings', 'icon' => 'dashicons-admin-settings'),
        );

        echo '<section class="mailrecord-dashboard-section">';
        echo '<h2>' . esc_html__('Quick Actions', 'mailrecord') . '</h2>';
        echo '<div class="mailrecord-quick-actions">';
        foreach ($actions as $action) {
            $url = add_query_arg(array('page' => $action['page']), admin_url('admin.php'));
            printf(
                '<a class="mailrecord-quick-action" href="%s"><span class="dashicons %s" aria-hidden="true"></span><span>%s</span></a>',
                esc_url($url),
                esc_attr($action['icon']),
                esc_html($action['label'])
            );
        }
        echo '</div></section>';
    }

    /** Render five latest submissions. */
    private function render_recent_submissions()
    {
        $query = new \MailRecord\Submissions\SubmissionQuery();
        $submissions = $query->get_many(array('per_page' => 5, 'page' => 1, 'orderby' => 'submitted_at', 'order' => 'DESC'));
        if (is_wp_error($submissions)) {
            $submissions = array();
        }
        $all_url = add_query_arg(array('page' => 'mailrecord-submissions'), admin_url('admin.php'));

        echo '<section class="mailrecord-dashboard-section">';
        echo '<div class="mailrecord-dashboard-section-heading"><h2>' . esc_html__('Recent Submissions', 'mailrecord') . '</h2>';
        printf('<a class="button" href="%s">%s</a>', esc_url($all_url), esc_html__('View All', 'mailrecord'));
        echo '</div><div class="mailrecord-dashboard-table-wrap"><table class="widefat striped">';
        echo '<thead><tr><th>' . esc_html__('ID', 'mailrecord') . '</th><th>' . esc_html__('Form', 'mailrecord') . '</th><th>' . esc_html__('Source', 'mailrecord') . '</th><th>' . esc_html__('Submitted', 'mailrecord') . '</th><th>' . esc_html__('Details', 'mailrecord') . '</th></tr></thead><tbody>';

        if (empty($submissions)) {
            echo '<tr><td colspan="5">' . esc_html__('No submissions have been recorded yet.', 'mailrecord') . '</td></tr>';
        } else {
            foreach ($submissions as $submission) {
                $id = isset($submission['id']) ? absint($submission['id']) : 0;
                $form = !empty($submission['form_name']) ? $submission['form_name'] : (isset($submission['form_id']) ? $submission['form_id'] : __('(Unknown form)', 'mailrecord'));
                $source = isset($submission['source_plugin']) ? $submission['source_plugin'] : '';
                $date = isset($submission['submitted_at']) ? $submission['submitted_at'] : '';
                $date_display = $date ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $date) : __('Unknown', 'mailrecord');
                $detail_url = add_query_arg(array('page' => 'mailrecord-submission-detail', 'id' => $id), admin_url('admin.php'));
                echo '<tr>';
                printf('<td>%d</td>', $id);
                printf('<td>%s</td>', esc_html($form));
                printf('<td>%s</td>', esc_html($source));
                printf('<td>%s</td>', esc_html($date_display));
                printf('<td><a href="%s">%s</a></td>', esc_url($detail_url), esc_html__('View', 'mailrecord'));
                echo '</tr>';
            }
        }
        echo '</tbody></table></div></section>';
    }

    /** Render five latest failed email records. */
    private function render_recent_failed_emails()
    {
        $query = new \MailRecord\Email\EmailQuery();
        $emails = $query->get_many(array('status' => 'failed', 'per_page' => 5, 'page' => 1, 'orderby' => 'attempted_at', 'order' => 'DESC'));
        if (is_wp_error($emails)) {
            $emails = array();
        }
        $all_url = add_query_arg(array('page' => 'mailrecord-failed-emails'), admin_url('admin.php'));

        echo '<section class="mailrecord-dashboard-section">';
        echo '<div class="mailrecord-dashboard-section-heading"><h2>' . esc_html__('Recent Failed Emails', 'mailrecord') . '</h2>';
        printf('<a class="button" href="%s">%s</a>', esc_url($all_url), esc_html__('View All', 'mailrecord'));
        echo '</div><div class="mailrecord-dashboard-table-wrap"><table class="widefat striped">';
        echo '<thead><tr><th>' . esc_html__('ID', 'mailrecord') . '</th><th>' . esc_html__('Sender', 'mailrecord') . '</th><th>' . esc_html__('Subject', 'mailrecord') . '</th><th>' . esc_html__('Error', 'mailrecord') . '</th><th>' . esc_html__('Attempted', 'mailrecord') . '</th></tr></thead><tbody>';

        if (empty($emails)) {
            echo '<tr><td colspan="5">' . esc_html__('No failed email records. Great!', 'mailrecord') . '</td></tr>';
        } else {
            foreach ($emails as $email) {
                $id = isset($email['id']) ? absint($email['id']) : 0;
                $sender = isset($email['sender']) ? $email['sender'] : '';
                $subject = !empty($email['subject']) ? $email['subject'] : __('(No subject)', 'mailrecord');
                $error = isset($email['error_message']) ? $email['error_message'] : '';
                $date = isset($email['attempted_at']) ? $email['attempted_at'] : '';
                $date_display = $date ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $date) : __('Unknown', 'mailrecord');
                echo '<tr>';
                printf('<td>%d</td>', $id);
                printf('<td>%s</td>', esc_html($sender));
                printf('<td>%s</td>', esc_html($subject));
                printf('<td>%s</td>', esc_html($error ? $error : __('No error message available.', 'mailrecord')));
                printf('<td>%s</td>', esc_html($date_display));
                echo '</tr>';
            }
        }
        echo '</tbody></table></div></section>';
    }

    /**
     * Render a dashboard statistic card.
     *
     * @param string $title Card title.
     * @param int    $value Statistic value.
     * @param string $description Card description.
     * @return void
     */
    private function render_stat_card(
        $title,
        $value,
        $description,
        $page_slug = ''
    ) {

        $card_url = '';
        if ('' !== $page_slug) {
            $card_url = add_query_arg(array('page' => $page_slug), admin_url('admin.php'));
        }

        echo '<div class="card mailrecord-stat-card" style="margin:0;max-width:none;padding:20px;">';

        printf(
            '<h2 style="margin:0 0 12px;font-size:14px;">%s</h2>',
            esc_html($title)
        );

        if ('' !== $card_url) {
            printf(
                '<p class="mailrecord-stat-number"><a href="%s">%s</a></p>',
                esc_url($card_url),
                esc_html(number_format_i18n($value))
            );
        } else {
            printf(
                '<p class="mailrecord-stat-number">%s</p>',
                esc_html(number_format_i18n($value))
            );
        }

        printf(
            '<p style="margin:0;color:#646970;">%s</p>',
            esc_html($description)
        );

        echo '</div>';
    }

    /**
     * Render the submissions page.
     *
     * @return void
     */
    public function render_submissions()
    {
        $this->require_admin_access();


        $controller = new SubmissionsController();

        $controller->render();
    }

    /**
     * Render individual submission details.
     *
     * @return void
     */
    public function render_submission_detail()
    {
        $this->require_admin_access();


        $controller = new SubmissionDetailController();

        $controller->render();
    }

    /**
     * Render the email logs page.
     *
     * @return void
     */
    public function render_email_logs()
    {
        $this->require_admin_access();


        $controller = new EmailLogsController();

        $controller->render();
    }

    /**
     * Render the failed emails page.
     *
     * @return void
     */
    public function render_failed_emails()
    {
        $this->require_admin_access();


        $controller = new FailedEmailsController();

        $controller->render();
    }

    /**
     * Render the integrations page.
     *
     * @return void
     */
    public function render_integrations()
    {
        $this->require_admin_access();


        $controller = new IntegrationsController();

        $controller->render();
    }

    /**
     * Render the settings page.
     *
     * @return void
     */
    public function render_settings()
    {
        $this->require_admin_access();


        $controller = new SettingsController();

        $controller->render();
    }
}