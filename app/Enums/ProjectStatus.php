<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case SUBMITTED = 'submitted';
    case REJECTED_PROPOSAL = 'rejected_proposal';
    case WAITING_IT_HEAD_PROPOSAL = 'waiting_it_head_proposal';
    case FSD_IN_PROGRESS = 'fsd_in_progress';
    case WAITING_USER_FSD_SIGN = 'waiting_user_fsd_sign';
    case REJECTED_FSD_SIGN = 'rejected_fsd_sign';
    case WAITING_IT_HEAD_FSD_SIGN = 'waiting_it_head_fsd_sign';
    case DEV_IN_PROGRESS = 'dev_in_progress';
    case IAT_IN_PROGRESS = 'iat_in_progress';
    case UAT_IN_PROGRESS = 'uat_in_progress';
    case CLOSED = 'closed';
    case CANCELLED_EXPIRED = 'cancelled_expired';

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => 'Pengajuan masuk - pemeriksaan System Analyst',
            self::REJECTED_PROPOSAL => 'Pengajuan ditolak',
            self::WAITING_IT_HEAD_PROPOSAL => 'Menunggu tanda tangan Head Department IT',
            self::FSD_IN_PROGRESS => 'Penyusunan Functional Document',
            self::WAITING_USER_FSD_SIGN => 'Menunggu tanda tangan pemohon',
            self::REJECTED_FSD_SIGN => 'Tanda tangan Functional Document perlu revisi',
            self::WAITING_IT_HEAD_FSD_SIGN => 'Menunggu tanda tangan Head Department IT',
            self::DEV_IN_PROGRESS => 'Development berjalan',
            self::IAT_IN_PROGRESS => 'Internal Acceptance Test',
            self::UAT_IN_PROGRESS => 'User Acceptance Test',
            self::CLOSED => 'Selesai',
            self::CANCELLED_EXPIRED => 'Dibatalkan karena melewati batas waktu',
        };
    }
}
