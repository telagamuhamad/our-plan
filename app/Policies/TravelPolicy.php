<?php

namespace App\Policies;

/**
 * Travel: semua anggota couple boleh melihat dan mengubah.
 */
class TravelPolicy extends CoupleOwnedPolicy {}
