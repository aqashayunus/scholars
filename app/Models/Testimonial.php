<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Testimonial extends Model
{
    protected $fillable = ['name', 'role', 'subject', 'quote', 'rating', 'photo', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
