<?php

namespace App\Models;

use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Model;

class Products extends Model
{
    public const REVIEW_APPROVED = 'approved';
    public const REVIEW_PENDING = 'pending';
    public const REVIEW_REJECTED = 'rejected';

    protected $fillable = [
        'name',
        'ean_code',
        'user_creator_id',
        'brand_id',
        'products_category_id',
        'rubro_id',
        'subrubro_id',
        'caracteristics',
        'weight',
        'um',
        'deleted',
        'review_status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $hidden = [
        'deleted',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function ($product) {
            foreach (['name', 'caracteristics', 'um'] as $field) {
                if (is_string($product->{$field})) {
                    $product->{$field} = TextNormalizer::upper($product->{$field});
                }
            }
        });
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_creator_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'products_category_id');
    }

    public function rubro()
    {
        return $this->belongsTo(Rubro::class, 'rubro_id');
    }

    public function subrubro()
    {
        return $this->belongsTo(Subrubro::class, 'subrubro_id');
    }

    public function scopeApproved($query)
    {
        return $query->where('deleted', 0)->where('review_status', self::REVIEW_APPROVED);
    }

    public static function getAllPaginate(Array $options)
    {
        $limit = $options['limit'];
        $sort = $options['sort_dir'];
        $sortBy = $options['sort_by'];
        $search = $options['search'];
        $query = self::query()->where('deleted', 0);
        if (!empty($sortBy)) $query->orderBy($sortBy, $sort);
        if (!empty($search)) $query->where('name LIKE', "%$search%");
        return $query->paginate($limit);
    }

    public static function getFirstSearch(string $search){
        $search = $search;
        $query = self::query()->where('deleted', 0)->whereLike('name', "%$search%")->limit(10);
        return $query->get();
    }

    public static function getFirstCode(string $search){
        $search = $search;
        $query = self::query()->where('deleted', 0)->whereLike("ean_code", "%$search%")->limit(10);
        return $query->get();
    }

}
