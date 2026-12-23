<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InspectionDocumentType extends Model {
    protected $fillable = ['code','name_mr','name_en','label_mr','label_en','sf_reference','source_status','sort_order'];
}
