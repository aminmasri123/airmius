<?php

namespace App\Models;

use App\Casts\EncryptedJson;
use App\Casts\EncryptedIban;
use App\Services\ClubYearPeriodResolver;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BankTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'club_id',
        'club_money_account_id',
        'invoice_id',
        'payment_id',
        'finance_entry_id',
        'imported_by',
        'transaction_hash',
        'booking_date',
        'amount',
        'currency',
        'debtor_name',
        'debtor_iban',
        'purpose',
        'status',
        'match_confidence',
        'match_reason',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'debtor_iban' => EncryptedIban::class,
            'booking_date' => 'date',
            'amount' => 'decimal:2',
            'match_confidence' => 'integer',
            'raw_data' => EncryptedJson::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $transaction) {
            if ($transaction->club_id && $transaction->booking_date) {
                $transaction->business_year_period_id ??= app(ClubYearPeriodResolver::class)->idFor(
                    (int) $transaction->club_id,
                    'business',
                    $transaction->booking_date,
                );
            }
        });
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function moneyAccount()
    {
        return $this->belongsTo(ClubMoneyAccount::class, 'club_money_account_id');
    }

    public function businessYearPeriod()
    {
        return $this->belongsTo(ClubYearPeriod::class, 'business_year_period_id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function financeEntry()
    {
        return $this->belongsTo(ClubFinanceEntry::class, 'finance_entry_id');
    }

    public function importer()
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
