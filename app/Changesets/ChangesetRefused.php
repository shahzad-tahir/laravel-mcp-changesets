<?php

namespace App\Changesets;

use RuntimeException;

/** The message is shown to assistants and reviewers, so it says what to do next. */
class ChangesetRefused extends RuntimeException {}
