<?php
declare(strict_types=1);

function entraid_configured(): bool
{
    return env_value('ENTRA_CLIENT_ID') !== ''
        && env_value('ENTRA_TENANT_ID') !== ''
        && env_value('ENTRA_CLIENT_SECRET') !== ''
        && env_value('ENTRA_REDIRECT_URI') !== '';
}

function oauth_redirect_uri(): string
{
    return env_value('ENTRA_REDIRECT_URI');
}
