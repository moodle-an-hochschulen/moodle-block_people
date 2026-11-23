<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Block "people"
 *
 * @package    block_people
 * @copyright  2013 Alexander Bias, Ulm University <alexander.bias@uni-ulm.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\html_writer;

/**
 * Class block_people
 *
 * @package    block_people
 * @copyright  2013 Alexander Bias, Ulm University <alexander.bias@uni-ulm.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_people extends block_base {
    /**
     * init function
     * @return void
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_people');
    }

    /**
     * applicable_formats function
     * @return array
     */
    public function applicable_formats() {
        return ['course-view' => true, 'site' => true];
    }

    /**
     * has_config function
     * @return bool
     */
    public function has_config() {
        return true;
    }

    /**
     * instance_allow_multiple function
     * @return bool
     */
    public function instance_allow_multiple() {
        return false;
    }

    /**
     * instance_can_be_hidden function
     * @return bool
     */
    public function instance_can_be_hidden() {
        // By default, instances can be hidden by the user.
        $hideblock = true;
        // If config 'hideblock' is disabled.
        if ((get_config('block_people', 'hideblock')) == '0') {
            // Set value to false, so instance cannot be hidden.
            $hideblock = false;
        }
        return $hideblock;
    }

    /**
     * get_content function
     * @return string
     */
    public function get_content() {
        global $COURSE, $CFG, $OUTPUT, $USER;

        // Require course library as course_can_view_participants() is used below
        // and course/lib.php is not loaded on every page which might render this block.
        require_once($CFG->dirroot . '/course/lib.php');

        if ($this->content !== null) {
            return $this->content;
        }

        if (empty($this->instance)) {
            $this->content = '';
            return $this->content;
        }

        // Prepare output.
        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        // Get context.
        $currentcontext = $this->page->context;

        // Get teachers separated by roles.
        $roles = get_config('block_people', 'roles');
        if (!empty($roles)) {
            $teacherroles = explode(',', $roles);

            // Determine if we should filter by the current user's groups.
            // When the course uses separate groups and the user does not have the
            // capability to access all groups, only show teachers from the user's group(s).
            $groupids = [];
            $groupmode = groups_get_course_groupmode($COURSE);
            if ($groupmode == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $currentcontext)) {
                $usergroups = groups_get_user_groups($COURSE->id, $USER->id);
                if (!empty($usergroups[0])) {
                    $groupids = $usergroups[0];
                }
            }

            $fields = 'ra.id AS raid, r.id AS roleid, r.sortorder, u.id, u.lastname, u.firstname, u.firstnamephonetic,
                            u.lastnamephonetic, u.middlename, u.alternatename, u.picture, u.imagealt, u.email, u.suspended';
            $sort = 'r.sortorder ASC, u.lastname ASC, u.firstname ASC';

            // Fetch teachers, merging results from all user groups if needed.
            if (!empty($groupids)) {
                $teachers = [];
                foreach ($groupids as $gid) {
                    $teachers = $teachers + get_role_users(
                        $teacherroles,
                        $currentcontext,
                        true,
                        $fields,
                        $sort,
                        true,
                        $gid
                    );
                }
            } else {
                $teachers = get_role_users(
                    $teacherroles,
                    $currentcontext,
                    true,
                    $fields,
                    $sort
                );
            }
        } else {
            $teachers = [];
        }

        // Get role names / aliases in course context.
        $rolenames = role_get_names($currentcontext, ROLENAME_ALIAS, true);

        // Get multiple roles config.
        $multipleroles = get_config('block_people', 'multipleroles');

        // Start teachers list.
        $this->content->text .= html_writer::start_tag('div', ['class' => 'teachers']);

        // Initialize running variables.
        $teacherrole = null;
        $displayedteachers = [];

        // Check every teacher.
        foreach ($teachers as $teacher) {
            // If the user is suspended, skip him.
            if ($teacher->suspended == true) {
                continue;
            }

            // If users should only be listed once.
            if (!$multipleroles) {
                // Continue if we have already shown this user.
                if (isset($displayedteachers[$teacher->id])) {
                    continue;
                }
                // Remember that we have shown this user.
                $displayedteachers[$teacher->id] = 1;

                // Otherwise.
            } else {
                // Continue if we have already shown this user.
                if (isset($displayedteachers[$teacher->id][$teacher->roleid])) {
                    continue;
                }
                // Remember that we have shown this user and his role.
                $displayedteachers[$teacher->id][$teacher->roleid] = 1;
            }

            // If we have to process a new role.
            if ($teacherrole != $teacher->roleid) {
                // End previous role list if necessary.
                if ($teacherrole != null) {
                    $this->content->text .= html_writer::end_tag('ul');
                }

                // Write heading and open new role list.
                $teacherrole = $teacher->roleid;
                $this->content->text .= html_writer::tag('h6', $rolenames[$teacherrole]);
                $this->content->text .= html_writer::start_tag('ul');
            }

            // Start output teacher.
            $this->content->text .= html_writer::start_tag('li');

            // Create user object for picture output.
            $user = new stdClass();
            $user->id = $teacher->id;
            $user->lastname = $teacher->lastname;
            $user->firstname = $teacher->firstname;
            $user->lastnamephonetic = $teacher->lastnamephonetic;
            $user->firstnamephonetic = $teacher->firstnamephonetic;
            $user->middlename = $teacher->middlename;
            $user->alternatename = $teacher->alternatename;
            $user->picture = $teacher->picture;
            $user->imagealt = $teacher->imagealt;
            $user->email = $teacher->email;

            // Teacher image.
            $this->content->text .= html_writer::start_tag('div', ['class' => 'image']);
            if (get_config('block_people', 'linkavatar') == 1 && has_capability('moodle/user:viewdetails', $currentcontext)) {
                $this->content->text .= $OUTPUT->user_picture(
                    $user,
                    ['size' => 35, 'link' => true, 'courseid' => $COURSE->id, 'includefullname' => false]
                );
            } else {
                $this->content->text .= $OUTPUT->user_picture(
                    $user,
                    ['size' => 35, 'link' => false, 'courseid' => $COURSE->id, 'includefullname' => false]
                );
            }
            $this->content->text .= html_writer::end_tag('div');

            // Teacher details.
            $this->content->text .= html_writer::start_tag('div', ['class' => 'details']);
            $this->content->text .= html_writer::start_tag('div', ['class' => 'name']);
            if (get_config('block_people', 'linkname') == 1 && has_capability('moodle/user:viewdetails', $currentcontext)) {
                $linkurl = new \core\url('/user/view.php', ['id' => $teacher->id, 'course' => $COURSE->id]);
                $this->content->text .= html_writer::link($linkurl, s(fullname($teacher)));
            } else {
                $this->content->text .= s(fullname($teacher));
            }
            $this->content->text .= html_writer::end_tag('div');
            $this->content->text .= html_writer::start_tag('div', ['class' => 'icons']);
            if (
                get_config('block_people', 'linkmessaging') == 1 &&
                    $CFG->messaging && has_capability('moodle/site:sendmessage', $currentcontext) && $teacher->id != $USER->id &&
                    \core_message\api::can_send_message($teacher->id, $USER->id)
            ) {
                $this->content->text .= html_writer::start_tag(
                    'a',
                    ['href' => new \core\url('/message/index.php', ['id' => $teacher->id]),
                    'title' => get_string(
                        'sendmessageto',
                        'core_message',
                        fullname($teacher)
                    ),
                    ]
                );
                $this->content->text .= $OUTPUT->pix_icon(
                    't/message',
                    get_string('sendmessageto', 'core_message', fullname($teacher)),
                    'moodle'
                );
                $this->content->text .= html_writer::end_tag('a');
            }
            $this->content->text .= html_writer::end_tag('div');
            $this->content->text .= html_writer::end_tag('div');

            // End output teacher.
            $this->content->text .= html_writer::end_tag('li');
        }

        // End role list if necessary.
        if ($teacherrole != null) {
            $this->content->text .= html_writer::end_tag('ul');
        }

        // End teachers list.
        $this->content->text .= html_writer::end_tag('div');

        // Output participants list if the setting linkparticipantspage is enabled.
        if ((get_config('block_people', 'linkparticipantspage')) != 0) {
            $this->content->text .= html_writer::start_tag('div', ['class' => 'participants']);
            $this->content->text .= html_writer::tag('h6', get_string('participants'));

            // Only if user is allow to see participants list.
            if (course_can_view_participants($currentcontext)) {
                $this->content->text .= html_writer::start_tag(
                    'a',
                    ['href' => new \core\url('/user/index.php', ['contextid' => $currentcontext->id]),
                    'title' => get_string('participants'),
                    ]
                );
                $this->content->text .= $OUTPUT->pix_icon(
                    'i/users',
                    get_string('participants', 'core'),
                    'moodle'
                );
                $this->content->text .= get_string('participantslist', 'block_people');
                $this->content->text .= html_writer::end_tag('a');
            } else {
                $this->content->text .= html_writer::start_tag('span', ['class' => 'hint']);
                $this->content->text .= get_string('noparticipantslist', 'block_people');
                $this->content->text .= html_writer::end_tag('span');
            }

            $this->content->text .= html_writer::end_tag('div');
        }

        return $this->content;
    }

    /**
     * Return the plugin config settings for external functions.
     *
     * @return stdClass the configs for both the block instance and plugin
     * @since Moodle 3.8
     */
    public function get_config_for_external() {

        // Return all settings for all users since it is safe (no private keys, etc..).
        $instanceconfigs = !empty($this->config) ? $this->config : new stdClass();
        $pluginconfigs = get_config('block_people');

        return (object) [
                'instance' => $instanceconfigs,
                'plugin' => $pluginconfigs,
        ];
    }
}
