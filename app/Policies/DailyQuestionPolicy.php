<?php

namespace App\Policies;

/**
 * DailyQuestion: semua anggota couple boleh melihat dan mengubah.
 */
class DailyQuestionPolicy extends CoupleOwnedPolicy {}
