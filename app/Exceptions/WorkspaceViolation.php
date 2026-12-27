<?php

namespace App\Exceptions;

use LogicException;

/** Dilempar saat kode mencoba menulis data lintas workspace. */
class WorkspaceViolation extends LogicException {}
