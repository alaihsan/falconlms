<?php

namespace App\Addons\Kolibri;

use RuntimeException;

/**
 * The Kolibri server did not answer, or answered something else than Kolibri does.
 */
class KolibriUnavailable extends RuntimeException {}
