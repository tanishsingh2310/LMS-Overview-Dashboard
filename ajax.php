<?php
define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

require_login();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

try {
    \local_universitydashboard\local\dashboard_access::require_access();
    require_sesskey();

    $action = required_param('action', PARAM_ALPHANUMEXT);
    $yearid = required_param('yearid', PARAM_INT);
    $semesterid = required_param('semesterid', PARAM_INT);
    if ($yearid < 1 || $semesterid < 1) {
        throw new \invalid_parameter_exception('The academic year and semester are required.');
    }
    $service = new \local_universitydashboard\local\dashboard_service($yearid, $semesterid);
    $categoryid = optional_param('categoryid', 0, PARAM_INT);

    switch ($action) {
        case 'overview':
            $data = $service->get_view(
                $categoryid, optional_param('metric', '', PARAM_ALPHANUMEXT), optional_param('userid', 0, PARAM_INT)
            );
            break;

        case 'metric_details':
            $data = $service->get_metric_details(
                required_param('school', PARAM_RAW_TRIMMED),
                required_param('metric', PARAM_ALPHANUMEXT),
                $categoryid
            );
            break;

        case 'students':
        case 'staff':
            $data = ['users' => $service->get_people($action, $categoryid, 0, true)];
            break;

        case 'student_courses':
        case 'staff_courses':
            $metric = required_param('metric', PARAM_ALPHANUMEXT);
            if (($action === 'student_courses') !== ($metric === 'students')) {
                throw new \invalid_parameter_exception('Invalid profile type.');
            }
            $data = $service->get_profile($categoryid, $metric, required_param('userid', PARAM_INT));
            break;

        default:
            throw new \invalid_parameter_exception('Unsupported dashboard action.');
    }
    echo json_encode(['success' => true, 'data' => $data], JSON_THROW_ON_ERROR);
} catch (\invalid_parameter_exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'This selection is no longer available in LearningPlex. Refresh to see the latest records.',
    ]);
} catch (\required_capability_exception $e) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'You do not have permission to access this dashboard.']);
} catch (\Throwable $e) {
    debugging('LearningPlex dashboard error: ' . $e->getMessage(), DEBUG_DEVELOPER);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'LearningPlex could not retrieve this report. Please try again.']);
}
exit;