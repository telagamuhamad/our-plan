<?php

namespace App\Services;

use App\Repositories\TravelPhotoRepository;
use App\Repositories\TravelRepository;
use App\Support\Media\MediaStorage;
use Exception;
use Illuminate\Support\Facades\Auth;

class TravelPhotoService
{
    protected $repository;

    protected $travelRepository;

    public function __construct(
        TravelPhotoRepository $repository,
        TravelRepository $travelRepository
    ) {
        $this->repository = $repository;
        $this->travelRepository = $travelRepository;
    }

    /**
     * Get all photos for a travel
     */
    public function getByTravel($travelId)
    {
        $travel = $this->travelRepository->findTravelById($travelId);

        return $this->repository->getByTravel($travelId);
    }

    /**
     * Upload photo to travel
     */
    public function upload($travelId, $photo, $caption = null)
    {
        $travel = $this->travelRepository->findTravelById($travelId);

        // Validate file
        if (! $photo->isValid()) {
            throw new Exception('File upload failed.');
        }

        // Validate file type
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        if (! in_array($photo->getMimeType(), $allowedTypes)) {
            throw new Exception('Invalid file type. Only JPEG, PNG, GIF, and WebP are allowed.');
        }

        // Validate file size (max 5MB)
        if ($photo->getSize() > 5 * 1024 * 1024) {
            throw new Exception('File size exceeds 5MB limit.');
        }

        // Store file
        $stored = app(MediaStorage::class)->storeImage($photo, 'travel-photos');

        // Get current max order
        $maxOrder = $this->repository->getByTravel($travelId)->max('order') ?? -1;

        $photoData = [
            'travel_id' => $travelId,
            'uploaded_by' => Auth::id(),
            'photo_path' => $stored->path,
            'thumb_path' => $stored->thumbPath,
            'width' => $stored->width,
            'height' => $stored->height,
            'mime_type' => $stored->mimeType,
            'size_bytes' => $stored->sizeBytes,
            'caption' => $caption,
            'order' => $maxOrder + 1,
        ];

        return $this->repository->create($photoData);
    }

    /**
     * Upload multiple photos
     */
    public function uploadMultiple($travelId, array $photos)
    {
        $results = [];
        $maxOrder = $this->repository->getByTravel($travelId)->max('order') ?? -1;

        foreach ($photos as $index => $photo) {
            try {
                $uploadedPhoto = $this->upload($travelId, $photo);
                // Update order to maintain sequence
                $uploadedPhoto->update(['order' => $maxOrder + $index + 1]);
                $results[] = [
                    'success' => true,
                    'photo' => $uploadedPhoto,
                ];
            } catch (Exception $e) {
                $results[] = [
                    'success' => false,
                    'error' => $e->getMessage(),
                    'filename' => $photo->getClientOriginalName(),
                ];
            }
        }

        return $results;
    }

    /**
     * Update photo caption
     */
    public function updateCaption($photoId, $caption)
    {
        $photo = $this->repository->find($photoId);

        if (! $photo) {
            throw new Exception('Photo not found.');
        }

        return $this->repository->update($photo, ['caption' => $caption]);
    }

    /**
     * Delete photo
     */
    public function delete($photoId)
    {
        $photo = $this->repository->find($photoId);

        if (! $photo) {
            throw new Exception('Photo not found.');
        }

        // Delete file from storage
        app(MediaStorage::class)->delete($photo->photo_path, $photo->thumb_path);

        return $this->repository->delete($photo);
    }

    /**
     * Update photos order
     */
    public function updateOrder(array $photoOrders)
    {
        return $this->repository->updateOrder($photoOrders);
    }
}
