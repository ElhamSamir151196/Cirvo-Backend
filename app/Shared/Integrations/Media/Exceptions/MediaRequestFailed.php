<?php

namespace App\Shared\Integrations\Media\Exceptions;

use RuntimeException;

/** The media provider's server API answered with an error or could not be reached. */
final class MediaRequestFailed extends RuntimeException {}
