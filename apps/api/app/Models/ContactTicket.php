<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ContactTicket extends Model
{
    protected $fillable = ['name', 'email', 'topic', 'message'];
}
