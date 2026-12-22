<?php

namespace App\Modules\Recording\Enums;

/** Life of a recording (SRS §8.4). */
enum RecordingStatus: string
{
    case Recording = 'recording';
    /** Recorded; waiting for Drive to be connected or for the upload to start. */
    case Pending = 'pending';
    case Uploading = 'uploading';
    /** A temporary problem; the host's browser tries again by itself. */
    case Retrying = 'retrying';
    case Uploaded = 'uploaded';
    /** Gave up; the host can retry. */
    case Failed = 'failed';
}
