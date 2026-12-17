<?php

namespace Modules\Users\Controllers;

use Modules\Users\Services\UserProfileService;

final class UserController
{
    public function __construct(
        private UserProfileService $users
    ) {
    }

    public function uploadCv(int $userId, array $file): void
    {
        $this->users->uploadCv($userId, $file);
    }

    public function profile(int $userId): ?array
    {
        return $this->users->find($userId);
    }

    public function updateCandidateProfile(
        int $userId,
        array $values,
        ?array $photo
    ): void {
        $this->users->updateCandidateProfile($userId, $values, $photo);
    }

    /**
     * Perfil profesional de un candidato visto por la empresa que tiene su postulación.
     */
    public function publicProfile(?array $user, int $candidateId): array
    {
        return $this->users->candidatePublicProfile($user, $candidateId);
    }

    public function downloadCv(?array $user, int $candidateId): void
    {
        $file = $this->users->cvForDownload($user, $candidateId);

        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $file['mime']);
        header(
            'Content-Disposition: attachment; filename="'
            . str_replace(['"', "\r", "\n"], '', $file['original_name'])
            . '"'
        );

        $data = $file['data'] ?? null;
        if ($data !== null) {
            header('Content-Length: ' . strlen($data));
            echo $data;
            return;
        }

        header('Content-Length: ' . filesize($file['path']));
        readfile($file['path']);
    }

    public function downloadProfilePhoto(?array $user, int $id): void
    {
        $photo = $this->users->profilePhotoForDownload($user, $id);

        header('Content-Type: ' . $photo['mime']);
        header('Cache-Control: private, max-age=3600');

        $data = $photo['data'] ?? null;
        if ($data !== null) {
            header('Content-Length: ' . strlen($data));
            echo $data;
            return;
        }

        header('Content-Length: ' . filesize($photo['path']));
        readfile($photo['path']);
    }

    public function deleteCv(int $userId): void
    {
        $this->users->deleteCv($userId);
    }
}
