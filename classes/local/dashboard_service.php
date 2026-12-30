<?php
namespace local_universitydashboard\local;

defined('MOODLE_INTERNAL') || die();

/**
 * LearningPlex reports for a validated academic year and semester.
 * Course statistics are term-specific. People directories are institution-wide.
 */
class dashboard_service {
    /** Course category name => institution profile value. */
    private const SCHOOL_MAP = [
        'GSFC University' => 'GSFCU',
        'SoICT (Erstwhile SoT)' => 'SoICT',
        'SoCEFS (Erstwhile SoT)' => 'SoCEFS',
        'SoLS (Erstwhile SoS)' => 'SoLS',
        'SoCIS (Erstwhile SoS)' => 'SoCIS',
        'SoM&E' => 'SoM&E',
    ];

    private const SCHOOL_NAMES = [
        'SoICT' => 'School of Information and Communication Technology',
        'SoCEFS' => 'School of Chemical Engineering and Fire Safety',
        'SoLS' => 'School of Life Sciences',
        'SoCIS' => 'School of Chemical and Industrial Sciences',
        'SoM&E' => 'School of Management and Entrepreneurship',
        'GSFCU' => 'GSFC University',
    ];

    private const ICONS = [
        'GSFCU' => 'university', 'SoICT' => 'monitor', 'SoCEFS' => 'flask',
        'SoLS' => 'leaf', 'SoCIS' => 'atom', 'SoM&E' => 'briefcase',
    ];

    private const ROLES = [
        'students' => 'students', 'teachers' => 'faculty',
        'visitingFaculty' => 'visiting', 'labInstructors' => 'lab',
    ];

    private const STAFF = ['faculty', 'visiting', 'lab'];
    private const TUTORIAL = 'LearningPlex Tutorials';

    /** Friendly display names for common activities and resources. */
    private const ACTIVITY_LABELS = [
        'assign' => 'Assignment',
        'assignment' => 'Assignment (Legacy)',
        'attendance' => 'Attendance',
        'book' => 'Book (Multi-page Resource)',
        'chat' => 'Live Chat',
        'choice' => 'Choice (Poll)',
        'data' => 'Database Activity',
        'feedback' => 'Feedback',
        'folder' => 'Folder',
        'forum' => 'Discussion Forum',
        'glossary' => 'Glossary',
        'h5pactivity' => 'H5P Interactive Content',
        'hvp' => 'H5P Interactive Content (Legacy)',
        'imscp' => 'IMS Content Package',
        'label' => 'Text and Media Area',
        'lesson' => 'Lesson',
        'lti' => 'External Learning Tool',
        'page' => 'Content Page',
        'qbank' => 'Question Bank',
        'quiz' => 'Quiz',
        'resource' => 'File / Document',
        'scorm' => 'SCORM Learning Package',
        'survey' => 'Survey',
        'url' => 'Web Link (URL)',
        'vpl' => 'Virtual Programming Lab (VPL)',
        'wiki' => 'Collaborative Wiki',
        'workshop' => 'Workshop (Peer Assessment)',
        'bigbluebuttonbn' => 'BigBlueButton Virtual Classroom',
        'customcert' => 'Certificate',
        'scheduler' => 'Appointment Scheduler',
        'questionnaire' => 'Questionnaire',
        'checklist' => 'Checklist',
        'hotpot' => 'Hot Potatoes Exercise',
        'game' => 'Learning Game',
        'journal' => 'Journal',
        'subsection' => 'Course Subsection',
    ];
    private $db;
    private array $categories;
    private array $years = [];
    private int $yearid = 0;
    private int $semesterid = 0;
    private array $schools = [];
    private array $roots = [];
    private array $paths = [];
    private ?array $counts = null;

    /** Only an initial overview can default to the first available term. */
    public function __construct(int $yearid = 0, int $semesterid = 0) {
        global $DB;
        $this->db = $DB;
        $this->categories = $DB->get_records('course_categories', [], 'name ASC, id ASC', 'id, parent, name');
        $children = [];
        foreach ($this->categories as $row) {
            $children[(int)$row->parent][] = $row;
        }

        foreach ($children[0] ?? [] as $year) {
            $name = self::plain($year->name);
            if (!preg_match('/^Academic Year\b/i', $name)) {
                continue;
            }
            $terms = [];
            foreach ($children[$year->id] ?? [] as $term) {
                $label = self::plain($term->name);
                if (in_array($label, ['Odd Sem', 'Even Sem'], true)) {
                    $terms[] = ['id' => (int)$term->id, 'name' => $label];
                }
            }
            if ($terms) {
                $this->years[] = ['id' => (int)$year->id, 'name' => $name, 'semesters' => $terms];
            }
        }

        if (!$yearid && !$semesterid && !$this->years) {
            return;
        }
        if (!$yearid && !$semesterid) {
            $yearid = $this->years[0]['id'];
            $semesterid = $this->years[0]['semesters'][0]['id'];
        }
        foreach ($this->years as $year) {
            if ($year['id'] === $yearid && in_array($semesterid, array_column($year['semesters'], 'id'), true)) {
                $this->yearid = $yearid;
                $this->semesterid = $semesterid;
                break;
            }
        }
        if (!$this->semesterid) {
            throw new \invalid_parameter_exception('Invalid academic year or semester.');
        }

        $byname = [];
        foreach ($children[$semesterid] ?? [] as $child) {
            $byname[self::plain($child->name)] ??= (int)$child->id;
        }
        foreach (self::SCHOOL_MAP as $name => $code) {
            $id = $byname[$name] ?? $byname[$code] ?? null;
            if (!$id) {
                continue;
            }
            $this->schools[$id] = $code;
            $stack = [$id];
            while ($stack) {
                $current = array_pop($stack);
                if (isset($this->roots[$current])) {
                    continue;
                }
                $this->roots[$current] = $id;
                foreach ($children[$current] ?? [] as $child) {
                    $stack[] = (int)$child->id;
                }
            }
        }
    }

    private static function plain(string $name): string {
        return trim(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function school(int $categoryid): string {
        if (!isset($this->schools[$categoryid])) {
            throw new \invalid_parameter_exception('School outside the selected semester.');
        }
        return $this->schools[$categoryid];
    }

    private function category_ids(int $categoryid, bool $university = false): array {
        $this->school($categoryid);
        return $university ? array_keys($this->roots) : array_keys($this->roots, $categoryid, true);
    }

    /**
     * Enabled enrolments, restricted to the supplied category IDs.
     * Keep historical enabled enrolments and deduplicate users/courses in reports.
     */
    private function enrolments(array $ids, array $roles, bool $people = false): array {
        global $CFG;
        [$catsql, $params] = $this->db->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'cat');
        [$rolesql, $roleparams] = $this->db->get_in_or_equal($roles, SQL_PARAMS_NAMED, 'role');
        $params += $roleparams + ['siteid' => SITEID, 'guest' => (int)$CFG->siteguest, 'ctx' => CONTEXT_SYSTEM];

        $sql = "FROM {course} c
                JOIN {enrol} e ON e.courseid = c.id AND e.status = 0
                JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.status = 0
                JOIN {user} u ON u.id = ue.userid
                JOIN {role_assignments} ra ON ra.userid = u.id
                JOIN {context} ctx ON ctx.id = ra.contextid
                JOIN {role} r ON r.id = ra.roleid
               WHERE c.category $catsql AND c.visible = 1 AND c.id <> :siteid
                 AND ctx.contextlevel = :ctx AND r.shortname $rolesql
                 AND u.deleted = 0 AND u.suspended = 0 AND u.id <> :guest";
        if ($people) {
            $sql .= ' AND c.fullname <> :tutorial';
            $params['tutorial'] = self::TUTORIAL;
        }
        return [$sql, $params];
    }

    /** University staff directories include all configured institutions. */
    private function directory_institutions(int $categoryid, array $roles): array {
        $code = $this->school($categoryid);
        $universitywide = $code === 'GSFCU' && !array_diff($roles, ['visiting', 'lab']);
        return $universitywide ? array_values(self::SCHOOL_MAP) : [$code];
    }

    /**
     * Institution-wide membership using existing system-level roles.
     * There is no course enrolment or academic-period condition in this query.
     */
    private function directory_members(int $categoryid, array $roles): array {
        global $CFG;
        [$rolesql, $roleparams] = $this->db->get_in_or_equal(
            $roles, SQL_PARAMS_NAMED, 'memberrole'
        );
        [$instsql, $instparams] = $this->db->get_in_or_equal(
            $this->directory_institutions($categoryid, $roles), SQL_PARAMS_NAMED, 'memberinst'
        );
        $sql = "FROM {user} u
                JOIN {role_assignments} ra ON ra.userid = u.id
                JOIN {context} ctx ON ctx.id = ra.contextid
                JOIN {role} r ON r.id = ra.roleid
               WHERE ctx.contextlevel = :memberctx
                 AND r.shortname $rolesql
                 AND u.institution $instsql
                 AND u.deleted = 0 AND u.suspended = 0 AND u.id <> :memberguest";
        return [$sql, $roleparams + $instparams + [
            'memberctx' => CONTEXT_SYSTEM, 'memberguest' => (int)$CFG->siteguest,
        ]];
    }

    /** Courses belonging to a directory are still restricted to the selected term. */
    
/**
 * Return enrolled courses within the selected
 * academic year and semester.
 *
 * Faculty can teach across multiple schools.
 * Students remain restricted to their home school.
 */
private function directory_scope(
    int $categoryid,
    array $roles
): array {
    $code = $this->school($categoryid);

    $isfaculty = in_array('faculty', $roles, true);

    $isuniversitystaff = $code === 'GSFCU'
        && !array_diff($roles, ['visiting', 'lab']);

    // Faculty course assignments can span all schools
    // within the selected academic year and semester.
    $universitywide = $isfaculty || $isuniversitystaff;

    $ids = $this->category_ids(
        $categoryid,
        $universitywide
    );

    [$sql, $params] = $this->enrolments(
        $ids,
        $roles,
        true
    );

    [$instsql, $instparams] = $this->db->get_in_or_equal(
        $this->directory_institutions($categoryid, $roles),
        SQL_PARAMS_NAMED,
        'inst'
    );

    return [
        $sql . " AND u.institution $instsql",
        $params + $instparams,
    ];
}


    /** Include courses with zero enrolments, using two queries for the selected term. */
    private function course_counts(): array {
        if ($this->counts !== null) {
            return $this->counts;
        }
        if (!$this->roots) {
            return $this->counts = [];
        }
        $ids = array_keys($this->roots);
        [$catsql, $params] = $this->db->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'cat');
        $courses = $this->db->get_records_sql(
            "SELECT c.id, c.category FROM {course} c
              WHERE c.category $catsql AND c.visible = 1 AND c.id <> :siteid",
            $params + ['siteid' => SITEID]
        );

        [$sql, $params] = $this->enrolments($ids, array_values(self::ROLES));
        $totals = $this->db->get_records_sql(
            "SELECT c.id,
                    COUNT(DISTINCT CASE WHEN r.shortname = :student THEN u.id END) AS students,
                    COUNT(DISTINCT CASE WHEN r.shortname <> :nonstaff THEN u.id END) AS staff
               $sql GROUP BY c.id",
            $params + ['student' => self::ROLES['students'], 'nonstaff' => self::ROLES['students']]
        );

        $this->counts = [];
        foreach ($courses as $course) {
            $id = (int)$course->id;
            $students = (int)($totals[$id]->students ?? 0);
            $staff = (int)($totals[$id]->staff ?? 0);
            $this->counts[$id] = [
                'root' => $this->roots[$course->category],
                'students' => $students,
                'staff' => $staff,
                'active' => $students >= 5 && $staff >= 1,
            ];
        }
        return $this->counts;
    }

    /** People totals are institution-wide. Course totals use the current semester. */
    public function get_dashboard(): array {
        $cards = [];
        foreach ($this->schools as $id => $code) {
            $university = $code === 'GSFCU';
            [$first, $second] = $university ? ['visitingFaculty', 'labInstructors'] : ['students', 'teachers'];
            [$sql, $params] = $this->directory_members($id, [self::ROLES[$first], self::ROLES[$second]]);
            $row = $this->db->get_record_sql(
                "SELECT COUNT(DISTINCT CASE WHEN r.shortname = :rolea THEN u.id END) AS counta,
                        COUNT(DISTINCT CASE WHEN r.shortname = :roleb THEN u.id END) AS countb
                   $sql",
                $params + ['rolea' => self::ROLES[$first], 'roleb' => self::ROLES[$second]]
            );

            $cards[$id] = [
                'id' => $id, 'categoryId' => $id, 'semesterId' => $this->semesterid,
                'academicYearId' => $this->yearid, 'type' => $university ? 'university' : 'school',
                'icon' => self::ICONS[$code], 'shortname' => $code, 'institution' => $code,
                'name' => self::SCHOOL_NAMES[$code], 'courses' => 0, 'activeCourses' => 0,
                $first => (int)$row->counta, $second => (int)$row->countb,
            ];
        }
        foreach ($this->course_counts() as $count) {
            $cards[$count['root']]['courses']++;
            $cards[$count['root']]['activeCourses'] += (int)$count['active'];
        }
        return [
            'academicYears' => $this->years, 'yearid' => $this->yearid, 'semesterid' => $this->semesterid,
            'schools' => array_values($cards), 'generatedAt' => time(),
        ];
    }

    /** Initial rendering and AJAX navigation share validated route handling. */
    public function get_view(int $categoryid = 0, string $metric = '', int $userid = 0): array {
        $records = [];
        if ($categoryid || $metric !== '' || $userid) {
            $school = $this->school($categoryid);
            if ($userid) {
                $records = $this->get_profile($categoryid, $metric, $userid);
            } else if ($metric !== '') {
                $records = $this->get_metric_details($school, $metric, $categoryid);
            }
        }
        return $this->get_dashboard() + [
            'categoryid' => $categoryid, 'metric' => $metric, 'userid' => $userid, 'records' => $records,
        ];
    }

    /**
     * Institution-wide people, with a semester-specific course count per person.
     * The left join keeps users with no enrolments in the current term.
     */
    public function get_people(string $metric, int $categoryid, int $userid = 0, bool $legacy = false): array {
        $roles = match ($metric) {
            'staff' => self::STAFF,
            'students', 'teachers', 'visitingFaculty', 'labInstructors' => [self::ROLES[$metric]],
            default => throw new \invalid_parameter_exception('Unknown people metric.'),
        };

        [$membersql, $memberparams] = $this->directory_members($categoryid, $roles);
        [$coursesql, $courseparams] = $this->directory_scope($categoryid, $roles);

        if ($userid > 0) {
            $membersql .= ' AND u.id = :profileid';
            $memberparams['profileid'] = $userid;
        }
        $users = $this->db->get_records_sql(
            "SELECT p.id, p.username, p.firstname, p.lastname, p.firstnamephonetic, p.lastnamephonetic,
                    p.middlename, p.alternatename, p.email, p.department, p.idnumber, p.institution,
                    p.lastaccess, COALESCE(enrolled.coursecount, 0) AS coursecount
               FROM {user} p
               JOIN (SELECT DISTINCT u.id $membersql) members ON members.id = p.id
          LEFT JOIN (SELECT u.id, COUNT(DISTINCT c.id) AS coursecount $coursesql GROUP BY u.id) enrolled
                 ON enrolled.id = p.id
           ORDER BY p.lastname, p.firstname, p.id",
            $memberparams + $courseparams
        );

        $rows = [];
        $student = $metric === 'students';
        foreach ($users as $user) {
            $access = (int)$user->lastaccess;
            $online = $access > 0 && time() - $access <= 300;
            $person = [
                'id' => (int)$user->id, 'username' => $user->username,
                'enrollmentNo' => $student ? $user->username : '', 'fullname' => fullname($user),
                'email' => (string)$user->email, 'department' => (string)$user->department,
                'idnumber' => (string)$user->idnumber, 'designation' => $student ? '' : (string)$user->idnumber,
                'institution' => (string)$user->institution, 'courseCount' => (int)$user->coursecount,
                'online' => $online, 'lastAccess' => $access ?: null,
            ];
            if ($legacy) {
                $person += [
                    'batchOrDesignation' => (string)$user->idnumber, 'batch' => $student ? (string)$user->idnumber : '',
                    'school' => $this->categories[$categoryid]->name, 'courses' => (int)$user->coursecount,
                    'status' => $online ? 'Online' : ($access ? 'Offline' : 'Never'),
                    'lastaccessraw' => $access, 'lastaccess' => $access ? userdate($access) : 'Never',
                ];
            }
            $rows[] = $person;
        }
        return $rows;
    }

    public function get_metric_details(string $school, string $metric, int $categoryid): array {
        $code = $this->school($categoryid);
        if ($code !== $school) {
            throw new \invalid_parameter_exception('School and category do not match.');
        }
        if (in_array($metric, ['courses', 'activeCourses'], true)) {
            return ['courses' => $this->courses($categoryid, $metric), 'users' => []];
        }
        $this->validate_metric($code, $metric);
        return ['courses' => [], 'users' => $this->get_people($metric, $categoryid)];
    }

    private function validate_metric(string $code, string $metric): void {
        $allowed = $code === 'GSFCU' ? ['visitingFaculty', 'labInstructors'] : ['students', 'teachers'];
        if (!in_array($metric, $allowed, true)) {
            throw new \invalid_parameter_exception('Invalid directory for this school.');
        }
    }

    public function get_profile(int $categoryid, string $metric, int $userid): array {
        $this->validate_metric($this->school($categoryid), $metric);
        if ($userid < 1) {
            throw new \invalid_parameter_exception('Invalid user.');
        }
        $people = $this->get_people($metric, $categoryid, $userid);
        if (!$people) {
            throw new \invalid_parameter_exception('User outside the selected directory.');
        }
        return ['user' => $people[0], 'courses' => $this->courses($categoryid, $metric, $userid)];
    }

    private function path(int $categoryid): string {
        if (!isset($this->paths[$categoryid])) {
            $parts = [];
            $id = $categoryid;
            while ($id && isset($this->categories[$id])) {
                $row = $this->categories[$id];
                array_unshift($parts, self::plain(format_string($row->name)));
                $id = (int)$row->parent;
            }
            $this->paths[$categoryid] = implode(' / ', $parts);
        }
        return $this->paths[$categoryid];
    }

    /**
     * Convert module identifiers to readable labels for report display.
     * Third-party modules use their installed language-pack name when available.
     */
    private function activity_label(string $module): string {
        if (isset(self::ACTIVITY_LABELS[$module])) {
            return self::ACTIVITY_LABELS[$module];
        }

        if (preg_match('/^[a-z][a-z0-9_]*$/', $module)) {
            $component = 'mod_' . $module;
            if (get_string_manager()->string_exists('modulename', $component)) {
                $label = self::plain(get_string('modulename', $component));
                if ($label !== '') {
                    return $label;
                }
            }
        }

        // Keep unknown modules visible even if no name is available.
        return ucwords(str_replace(['_', '-'], ' ', $module));
    }

    /** Format the visible activity labels without changing the underlying totals. */
    private function activity_display_counts(array $counts): array {
        $result = [];
        foreach ($counts as $module => $count) {
            $label = $this->activity_label((string)$module);
            // Distinct module types may share a display name. Preserve both counts.
            $result[$label] = ($result[$label] ?? 0) + (int)$count;
        }
        ksort($result, SORT_NATURAL | SORT_FLAG_CASE);
        return $result;
    }

    /** Fetch records in batches. Profile courses remain year-and-semester specific. */
    private function courses(int $categoryid, string $metric, int $userid = 0): array {
        if ($userid) {
            [$sql, $params] = $this->directory_scope($categoryid, [self::ROLES[$metric]]);
            $params += ['person' => $userid, 'accessuser' => $userid];
            $sql = "SELECT c.id, c.category, c.fullname, c.shortname, ula.timeaccess
                      FROM {course} c
                      JOIN (SELECT DISTINCT c.id $sql AND u.id = :person) enrolled ON enrolled.id = c.id
                 LEFT JOIN {user_lastaccess} ula ON ula.courseid = c.id AND ula.userid = :accessuser";
        } else {
            [$catsql, $params] = $this->db->get_in_or_equal(
                $this->category_ids($categoryid), SQL_PARAMS_NAMED, 'cat'
            );
            $params['siteid'] = SITEID;
            $sql = "SELECT c.id, c.category, c.fullname, c.shortname FROM {course} c
                     WHERE c.category $catsql AND c.visible = 1 AND c.id <> :siteid";
        }

        $courses = $this->db->get_records_sql($sql . ' ORDER BY c.fullname, c.id', $params);
        $counts = $metric === 'students' ? [] : $this->course_counts();
        if ($metric === 'activeCourses') {
            $courses = array_filter($courses, static fn($c) => !empty($counts[$c->id]['active']));
        }

        $names = $activities = [];
        foreach (array_chunk(array_keys($courses), 500) as $chunk) {
            [$insql, $params] = $this->db->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'cid');
            if (!$userid || $metric === 'students') {
                global $CFG;
                [$rolesql, $roleparams] = $this->db->get_in_or_equal(self::STAFF, SQL_PARAMS_NAMED, 'staff');
                $records = $this->db->get_recordset_sql(
                    "SELECT DISTINCT e.courseid, u.id, u.firstname, u.lastname, u.firstnamephonetic,
                            u.lastnamephonetic, u.middlename, u.alternatename
                       FROM {enrol} e
                       JOIN {user_enrolments} ue ON ue.enrolid = e.id
                       JOIN {user} u ON u.id = ue.userid
                       JOIN {role_assignments} ra ON ra.userid = u.id
                       JOIN {context} ctx ON ctx.id = ra.contextid
                       JOIN {role} r ON r.id = ra.roleid
                      WHERE e.courseid $insql AND e.status = 0 AND ue.status = 0
                        AND ctx.contextlevel = :ctx AND r.shortname $rolesql
                        AND u.deleted = 0 AND u.suspended = 0 AND u.id <> :guest
                   ORDER BY u.lastname, u.firstname, u.id",
                    $params + $roleparams + ['ctx' => CONTEXT_SYSTEM, 'guest' => (int)$CFG->siteguest]
                );
                foreach ($records as $person) {
                    $names[$person->courseid][] = fullname($person);
                }
                $records->close();
            }
            if ($metric !== 'students') {
                $records = $this->db->get_recordset_sql(
                    "SELECT cm.course, m.name, COUNT(cm.id) AS total
                       FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
                      WHERE cm.course $insql AND cm.visible = 1 AND cm.deletioninprogress = 0
                   GROUP BY cm.course, m.name ORDER BY m.name",
                    $params
                );
                foreach ($records as $item) {
                    $activities[$item->course][$item->name] = (int)$item->total;
                }
                $records->close();
            }
        }

        $rows = [];
        foreach ($courses as $course) {
            $id = (int)$course->id;
            $access = (int)($course->timeaccess ?? 0);
            $row = [
                'id' => $id, 'fullname' => self::plain(format_string($course->fullname)),
                'shortname' => $course->shortname, 'categoryPath' => $this->path((int)$course->category),
                'categoryid' => (int)$course->category,
                'teachers' => $names[$id] ?? [], 'studentCount' => $counts[$id]['students'] ?? 0,
                'activities' => $this->activity_display_counts($activities[$id] ?? []), 'lastAccess' => $access ?: null,
                'visible' => true, 'url' => (new \moodle_url('/course/view.php', ['id' => $id]))->out(false),
            ];
            if ($userid) {
                $row['lastaccess'] = $access ? userdate($access) : 'Never';
                $row['lastaccessraw'] = $access;
                if ($metric !== 'students') {
                    $row['activitiesResources'] = array_sum($row['activities']);
                    $row['breakdown'] = $activities[$id] ?? [];
                    $row['students'] = $row['studentCount'];
                } else {
                    unset($row['studentCount'], $row['activities']);
                }
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
