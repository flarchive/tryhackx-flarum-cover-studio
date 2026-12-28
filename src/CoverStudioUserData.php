<?php

namespace TryHackX\CoverStudio;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Flarum\User\User;
use Illuminate\Database\UniqueConstraintViolationException;
use TryHackX\CoverStudio\Support\Focus;

/**
 * @property int         $user_id
 * @property int|null    $cover_file_id
 * @property string|null $cover_url
 * @property string|null $cover_thumb_url
 * @property float       $cover_focus_x
 * @property float       $cover_focus_y
 * @property float       $cover_zoom
 * @property float|null  $cover_phone_x
 * @property float|null  $cover_phone_y
 * @property float|null  $cover_phone_zoom
 * @property int|null    $avatar_file_id
 * @property string|null $avatar_original_url
 * @property float       $avatar_focus_x
 * @property float       $avatar_focus_y
 * @property float       $avatar_zoom
 * @property bool        $cover_own
 * @property bool        $avatar_own
 * @property Carbon|null $cover_changed_at
 * @property Carbon|null $cover_locked_until
 */
class CoverStudioUserData extends AbstractModel
{
    public const NO_COVER = [
        'cover_file_id' => null,
        'cover_own' => false,
        'cover_url' => null,
        'cover_thumb_url' => null,
        'cover_focus_x' => Focus::DEFAULT,
        'cover_focus_y' => Focus::DEFAULT,
        'cover_zoom' => Focus::ZOOM_DEFAULT,
        'cover_phone_x' => null,
        'cover_phone_y' => null,
        'cover_phone_zoom' => null,
    ];

    public const NO_AVATAR = [
        'avatar_file_id' => null,
        'avatar_own' => false,
        'avatar_original_url' => null,
        'avatar_focus_x' => Focus::DEFAULT,
        'avatar_focus_y' => Focus::DEFAULT,
        'avatar_zoom' => Focus::ZOOM_DEFAULT,
    ];

    protected $table = 'cover_studio_user_data';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    protected $casts = [
        'user_id'            => 'int',
        'cover_file_id'      => 'int',
        'cover_focus_x'      => 'float',
        'cover_focus_y'      => 'float',
        'cover_zoom'         => 'float',
        'cover_phone_x'      => 'float',
        'cover_phone_y'      => 'float',
        'cover_phone_zoom'   => 'float',
        'avatar_file_id'     => 'int',
        'avatar_focus_x'     => 'float',
        'avatar_focus_y'     => 'float',
        'avatar_zoom'        => 'float',
        'cover_own'          => 'bool',
        'avatar_own'         => 'bool',
        'cover_changed_at'   => 'datetime',
        'cover_locked_until' => 'datetime',
    ];

    protected static ?bool $tableAvailable = null;

    public static function forUser(User $user): self
    {
        $data = $user->coverStudioData;

        if ($data === null) {
            $data = self::query()->find($user->id) ?? new self(['user_id' => $user->id]);
            $user->setRelation('coverStudioData', $data);
        }

        return $data;
    }

    public static function usesFile(int $fileId): bool
    {
        return self::query()->where('cover_file_id', $fileId)->orWhere('avatar_file_id', $fileId)->exists();
    }

    /**
     * @param array<int, int> $fileIds
     * @return list<int>
     */
    public static function filesInUse(array $fileIds): array
    {
        $rows = self::query()->whereIn('cover_file_id', $fileIds)->orWhereIn('avatar_file_id', $fileIds)->get(['cover_file_id', 'avatar_file_id']);

        return array_values(array_intersect($fileIds, $rows->pluck('cover_file_id')->merge($rows->pluck('avatar_file_id'))->all()));
    }

    public static function purgeEmpty(): void
    {
        self::query()
            ->whereNull('cover_file_id')
            ->whereNull('avatar_file_id')
            ->where(fn ($query) => $query->whereNull('cover_locked_until')->orWhere('cover_locked_until', '<', Carbon::now()))
            ->delete();
    }

    public function coverLocked(): bool
    {
        return $this->cover_locked_until !== null && $this->cover_locked_until->isFuture();
    }

    public function saveOrPurge(): void
    {
        if ($this->cover_file_id === null && $this->avatar_file_id === null && !$this->coverLocked()) {
            if ($this->exists) {
                $this->delete();
            }

            return;
        }

        try {
            $this->save();
        } catch (UniqueConstraintViolationException) {
            $this->mergeIntoExisting();
        }
    }

    protected function mergeIntoExisting(): void
    {
        $changes = $this->getDirty();

        $this->newQuery()->whereKey($this->user_id)->update($changes);
        $this->setRawAttributes($this->newQuery()->findOrFail($this->user_id)->getAttributes(), true);
        $this->exists = true;
    }

    public static function tableAvailable(): bool
    {
        if (self::$tableAvailable === null) {
            $instance = new self();

            self::$tableAvailable = $instance->getConnection()
                ->getSchemaBuilder()
                ->hasTable($instance->getTable());
        }

        return self::$tableAvailable;
    }
}
