<?php

namespace App\Models;

use App\Support\Tenancy\AppartientOrganisation;
use Illuminate\Database\Eloquent\Model;

/** Base de tous les modèles cloisonnés par organisation. */
abstract class Modele extends Model
{
    use AppartientOrganisation;

    protected $guarded = ['id'];
}
