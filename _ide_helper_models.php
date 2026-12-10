<?php

// @formatter:off
// phpcs:ignoreFile
/**
 * A helper file for your Eloquent Models
 * Copy the phpDocs from this file to the correct Model,
 * And remove them from this file, to prevent double declarations.
 *
 * @author Barry vd. Heuvel <barryvdh@gmail.com>
 */


namespace App\Models{
/**
 * @property int $id
 * @property string $symbol
 * @property string $src_currency
 * @property string $dst_currency
 * @property numeric $min_amount
 * @property numeric $tick_size
 * @property numeric|null $last_price
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Order> $orders
 * @property-read int|null $orders_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Strategy> $strategies
 * @property-read int|null $strategies_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereDstCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereLastPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereMinAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereSrcCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereSymbol($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereTickSize($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MarketPair whereUpdatedAt($value)
 */
	class MarketPair extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $market_pair_id
 * @property int|null $strategy_id
 * @property string|null $nobitex_order_id
 * @property string $type
 * @property string $execution_type
 * @property numeric $price
 * @property numeric $amount
 * @property numeric $filled_amount
 * @property numeric|null $stop_loss
 * @property numeric|null $take_profit
 * @property numeric $fee
 * @property string $status
 * @property string|null $error_message
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\MarketPair $marketPair
 * @property-read \App\Models\Strategy|null $strategy
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereErrorMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereExecutionType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereFee($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereFilledAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereMarketPairId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereNobitexOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order wherePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereStopLoss($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereStrategyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereTakeProfit($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Order whereUpdatedAt($value)
 */
	class Order extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $symbol
 * @property bool $is_closed
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs whereIsClosed($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs whereSymbol($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Pairs whereUpdatedAt($value)
 */
	class Pairs extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $market_pair_id
 * @property string $name
 * @property string $type
 * @property array<array-key, mixed> $config
 * @property numeric $allocated_capital
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\MarketPair $marketPair
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Order> $orders
 * @property-read int|null $orders_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereAllocatedCapital($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereConfig($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereMarketPairId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Strategy whereUpdatedAt($value)
 */
	class Strategy extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read \App\Models\UserPairs|null $userPairs
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUpdatedAt($value)
 */
	class User extends \Eloquent {}
}

namespace App\Models{
/**
 * @property int $id
 * @property int $user_id
 * @property array<array-key, mixed> $setting
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs whereSetting($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserPairs whereUserId($value)
 */
	class UserPairs extends \Eloquent {}
}

