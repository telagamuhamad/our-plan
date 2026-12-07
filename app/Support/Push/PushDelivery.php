<?php

namespace App\Support\Push;

enum PushDelivery
{
    case Sent;

    /** Browser sudah mencabut langganan (404/410): baris langganan dihapus. */
    case Expired;

    /** Gagal sementara (jaringan, 5xx, 429): langganan disimpan. */
    case Failed;
}
