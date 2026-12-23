<?php

declare(strict_types=1);

/*
 * This file is part of SolidTrack project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace App\Domain\Workspace;

/**
 * Carries the answers from the onboarding form to the listener that creates the workspace settings.
 *
 * The platform creates the workspace from the submitted form and only then announces it, and the
 * announcement does not carry the form's extra fields. The form hands them over here, in between.
 * One request creates one workspace, so the holder is taken (and emptied) by the first reader.
 */
final class PendingWorkspaceDefaults
{
    private ?WorkspaceDefaults $defaults = null;

    public function hold(WorkspaceDefaults $defaults): void
    {
        $this->defaults = $defaults;
    }

    public function take(): WorkspaceDefaults
    {
        $defaults = $this->defaults ?? new WorkspaceDefaults();
        $this->defaults = null;

        return $defaults;
    }
}
