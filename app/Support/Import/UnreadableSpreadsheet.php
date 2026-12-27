<?php

namespace App\Support\Import;

use RuntimeException;

/** File tidak bisa dipakai. Pesannya ditampilkan apa adanya ke pengguna. */
class UnreadableSpreadsheet extends RuntimeException {}
