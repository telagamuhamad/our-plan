<?php

namespace App\Policies;

/**
 * Meeting: semua anggota couple boleh melihat dan mengubah.
 */
class MeetingPolicy extends CoupleOwnedPolicy {}
