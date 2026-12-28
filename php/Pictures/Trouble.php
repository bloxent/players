<?php

declare(strict_types=1);

namespace Players\Pictures;

use RuntimeException;

/** Why there are no pictures of the game: "away" (Mojang does not answer), "broken" (not what was promised) or "room" (nowhere to keep them). */
final class Trouble extends RuntimeException {}
