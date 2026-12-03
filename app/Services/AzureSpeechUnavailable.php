<?php

namespace App\Services;

use RuntimeException;

/** Azure Speech can not be used right now (rejected key, outage, timeout) and there is no local replacement. */
class AzureSpeechUnavailable extends RuntimeException {}
