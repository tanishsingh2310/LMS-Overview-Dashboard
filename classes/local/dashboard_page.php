<?php
namespace local_universitydashboard\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Renders the built React dashboard inside LearningPlex.
 */
class dashboard_page {
    public static function render(): void {
        global $OUTPUT;

        $plugindir = dirname(__DIR__, 2);
        $builddir = $plugindir . '/build/ui';
        $manifestpath = $builddir . '/manifest.json';

        if (!is_readable($manifestpath)) {
            echo $OUTPUT->notification(
                'Dashboard frontend build not found. Run npm run build in the ui directory.',
                \core\output\notification::NOTIFY_WARNING
            );
            return;
        }

        $manifest = json_decode(
            file_get_contents($manifestpath),
            true
        );

        if (
            !is_array($manifest) ||
            empty($manifest['src/main.jsx']['file'])
        ) {
            echo $OUTPUT->notification(
                'The dashboard frontend manifest is missing or invalid.',
                \core\output\notification::NOTIFY_ERROR
            );
            return;
        }

        $entry = $manifest['src/main.jsx'];
        $baseurl = new \moodle_url('/local/universitydashboard/build/ui');

        if (!empty($entry['css']) && is_array($entry['css'])) {
            foreach ($entry['css'] as $cssfile) {
                $cssurl = new \moodle_url(
                    $baseurl->out(false) . '/' . $cssfile
                );

                echo \html_writer::empty_tag('link', [
                    'rel' => 'stylesheet',
                    'href' => $cssurl->out(false),
                ]);
            }
        }

        // Both the standalone and custom page routes have already checked dashboard access.
        // Embed only this view, so refresh needs no second round trip or intermediate page.
        $yearid = optional_param('lpyear', 0, PARAM_INT);
        $semesterid = optional_param('lpsem', 0, PARAM_INT);
        $categoryid = optional_param('lpschool', 0, PARAM_INT);
        $metric = optional_param('lpmetric', '', PARAM_ALPHANUMEXT);
        $userid = optional_param('lpuser', 0, PARAM_INT);
        try {
            try {
                $service = new dashboard_service($yearid, $semesterid);
                $initial = $service->get_view($categoryid, $metric, $userid);
            } catch (\invalid_parameter_exception $e) {
                // A bookmark may outlive a category, role or enrolment.
                $service = $service ?? new dashboard_service();
                $initial = $service->get_view();
                $initial['notice'] = 'This selection is no longer available. Showing the academic overview.';
            }
            $json = json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT |
                JSON_HEX_APOS | JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            debugging('LearningPlex dashboard error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            echo $OUTPUT->notification(
                'LearningPlex could not retrieve this report. Refresh the page to try again.',
                \core\output\notification::NOTIFY_ERROR
            );
            return;
        }
        echo \html_writer::tag('script', $json, ['type' => 'application/json', 'id' => 'lp-initial']);

        echo \html_writer::div('', '', [
            'id' => 'root',
            'data-endpoint' => (new \moodle_url(
                '/local/universitydashboard/ajax.php'
            ))->out(false),
            'data-sesskey' => sesskey(),
        ]);

        $scripturl = new \moodle_url(
            $baseurl->out(false) . '/' . $entry['file']
        );

        echo \html_writer::tag('script', '', [
            'type' => 'module',
            'src' => $scripturl->out(false),
        ]);
    }
}