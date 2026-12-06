<?php

namespace App\Policies;

/**
 * TravelPhoto: semua anggota couple boleh melihat dan mengubah.
 */
class TravelPhotoPolicy extends CoupleOwnedPolicy {}
