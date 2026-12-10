<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginAttempt extends Model
{
    protected $fillable = [
        'login',
        'ip_address',
        'user_agent',
        'channel',
        'status',
        'reason',
    ];

    public function getBrowserAttribute(): string
    {
        $userAgent = $this->user_agent ?? '';
        $browsers = [
            '/Brave\/([\d.]+)/i' => 'Brave',
            '/(?:Edge|Edg(?:A|iOS)?)\/([\d.]+)/i' => 'Microsoft Edge',
            '/(?:OPR|Opera)\/([\d.]+)/i' => 'Opera',
            '/SamsungBrowser\/([\d.]+)/i' => 'Samsung Internet',
            '/Vivaldi\/([\d.]+)/i' => 'Vivaldi',
            '/(?:Firefox|FxiOS)\/([\d.]+)/i' => 'Firefox',
            '/(?:CriOS|Chrome)\/([\d.]+)/i' => 'Chrome',
            '/Version\/([\d.]+).*Safari/i' => 'Safari',
        ];

        foreach ($browsers as $pattern => $name) {
            if (preg_match($pattern, $userAgent, $matches)) {
                return $name.' '.$matches[1];
            }
        }

        return $userAgent === '' ? 'Unknown' : 'Other';
    }
}
