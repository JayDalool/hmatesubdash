<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_id', 'name', 'location', 'subscription_start_date', 'subscription_end_date', 'price_per_month', 'db_host'
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }


    public function notes()
    {
        return $this->hasMany(Note::class);
    }
}
