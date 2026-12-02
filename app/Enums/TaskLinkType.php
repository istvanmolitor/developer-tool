<?php

namespace App\Enums;

use App\Models\TaskLink;

/**
 * The kind of relationship a {@see TaskLink} expresses between a
 * source and a target task (Jira-style issue link types).
 *
 * A link is stored once, in the direction source → target. The *outward* label
 * reads from the source's side ("source blokkolja target"), the *inward* label
 * from the target's side ("target blokkolva ettől: source"). Symmetric types
 * (relates) read the same from both sides.
 */
enum TaskLinkType: string
{
    /** Source blocks target: target may not run until source is finished. */
    case Blocks = 'blocks';

    /** Source depends on target: source may not run until target is finished. */
    case DependsOn = 'depends_on';

    /** Loose, non-blocking association between the two tasks. */
    case Relates = 'relates';

    /** Source duplicates target. */
    case Duplicates = 'duplicates';

    /** Source is a clone of target. */
    case Clones = 'clones';

    /** Source causes target. */
    case Causes = 'causes';

    /**
     * Label from the source task's perspective (source → target).
     */
    public function outwardLabel(): string
    {
        return match ($this) {
            self::Blocks => 'blokkolja',
            self::DependsOn => 'függ ettől',
            self::Relates => 'kapcsolódik ehhez',
            self::Duplicates => 'duplikátuma ennek',
            self::Clones => 'klónja ennek',
            self::Causes => 'okozza ezt',
        };
    }

    /**
     * Label from the target task's perspective (target ← source).
     */
    public function inwardLabel(): string
    {
        return match ($this) {
            self::Blocks => 'blokkolva ettől',
            self::DependsOn => 'szükséges ehhez',
            self::Relates => 'kapcsolódik ehhez',
            self::Duplicates => 'duplikálva ezzel',
            self::Clones => 'klónozva ebbe',
            self::Causes => 'okozva ettől',
        };
    }

    /**
     * Whether the two sides read the same (direction carries no extra meaning).
     */
    public function isSymmetric(): bool
    {
        return $this === self::Relates;
    }

    /**
     * Whether this type makes the source wait for the target to finish.
     *
     * "source depends on target" means the source is held back until the target
     * is done — the only type whose *source* is the blocked side.
     */
    public function sourceWaitsForTarget(): bool
    {
        return $this === self::DependsOn;
    }

    /**
     * Whether this type makes the target wait for the source to finish.
     *
     * "source blocks target" means the target is held back until the source is
     * done — the only type whose *target* is the blocked side.
     */
    public function targetWaitsForSource(): bool
    {
        return $this === self::Blocks;
    }

    /**
     * Whether this type gates auto-run at all (either side waits on the other).
     */
    public function isBlocking(): bool
    {
        return $this->sourceWaitsForTarget() || $this->targetWaitsForSource();
    }
}
