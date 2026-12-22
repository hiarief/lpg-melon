<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /** Batas atas wajar, agar salah ketik (kelebihan nol) tertolak sebelum tersimpan. */
    protected const MAX_AMOUNT = 100_000_000;

    protected const MAX_QTY = 1_000;
}
