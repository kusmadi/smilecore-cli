<?php

declare(strict_types=1);

namespace SmileCore\Cli;

use SmileCore\Cli\Command\ApiDocsCommand;
use SmileCore\Cli\Command\ApiTokenCommand;
use SmileCore\Cli\Command\ApiTokenListCommand;
use SmileCore\Cli\Command\ApiTokenRevokeCommand;
use SmileCore\Cli\Command\AuthInstallCommand;
use SmileCore\Cli\Command\BakeCommand;
use SmileCore\Cli\Command\BenchmarkCommand;
use SmileCore\Cli\Command\CacheClearCommand;
use SmileCore\Cli\Command\ConfigCacheCommand;
use SmileCore\Cli\Command\ConfigClearCommand;
use SmileCore\Cli\Command\DbBackupCommand;
use SmileCore\Cli\Command\DbSeedCommand;
use SmileCore\Cli\Command\DbShowCommand;
use SmileCore\Cli\Command\DoctorCommand;
use SmileCore\Cli\Command\LandingBuildCommand;
use SmileCore\Cli\Command\LandingExportCommand;
use SmileCore\Cli\Command\LandingPreviewCommand;
use SmileCore\Cli\Command\LandingPublishCommand;
use SmileCore\Cli\Command\LandingRollbackCommand;
use SmileCore\Cli\Command\LandingVersionsCommand;
use SmileCore\Cli\Command\LogRotateCommand;
use SmileCore\Cli\Command\MailTestCommand;
use SmileCore\Cli\Command\MakeAdminCommand;
use SmileCore\Cli\Command\MakeControllerCommand;
use SmileCore\Cli\Command\MakeDashboardCommand;
use SmileCore\Cli\Command\MakeFactoryCommand;
use SmileCore\Cli\Command\MakeJobCommand;
use SmileCore\Cli\Command\MakeLandingCommand;
use SmileCore\Cli\Command\MakeLandingPageCommand;
use SmileCore\Cli\Command\MakeMiddlewareCommand;
use SmileCore\Cli\Command\MakeMigrationCommand;
use SmileCore\Cli\Command\MakeModelCommand;
use SmileCore\Cli\Command\MakePermissionCommand;
use SmileCore\Cli\Command\MakeRequestCommand;
use SmileCore\Cli\Command\MakeRoleCommand;
use SmileCore\Cli\Command\MakeSeederCommand;
use SmileCore\Cli\Command\MakeServiceCommand;
use SmileCore\Cli\Command\MigrateCommand;
use SmileCore\Cli\Command\MigrateRollbackCommand;
use SmileCore\Cli\Command\MigrateStatusCommand;
use SmileCore\Cli\Command\NewCommand;
use SmileCore\Cli\Command\ProxyCloudflareCommand;
use SmileCore\Cli\Command\QueueFailedCommand;
use SmileCore\Cli\Command\QueueRetryCommand;
use SmileCore\Cli\Command\QueueWorkCommand;
use SmileCore\Cli\Command\RoleAssignCommand;
use SmileCore\Cli\Command\RoleGrantCommand;
use SmileCore\Cli\Command\RouteCacheCommand;
use SmileCore\Cli\Command\RouteClearCommand;
use SmileCore\Cli\Command\RouteListCommand;
use SmileCore\Cli\Command\ScheduleRunCommand;
use SmileCore\Cli\Command\ServeCommand;
use SmileCore\Cli\Command\StorageLinkCommand;
use SmileCore\Cli\Command\ThemeCurrentCommand;
use SmileCore\Cli\Command\ThemeCustomizeCommand;
use SmileCore\Cli\Command\ThemeInstallCommand;
use SmileCore\Cli\Command\ThemeListCommand;
use SmileCore\Cli\Command\ThemePreviewCommand;
use SmileCore\Cli\Command\ThemeRemoveCommand;
use SmileCore\Cli\Command\ThemeUpdateCommand;
use SmileCore\Cli\Command\ThemeUseCommand;
use SmileCore\Cli\Command\TwoFactorResetCommand;
use SmileCore\Cli\Command\UserRolesCommand;
use SmileCore\Cli\Command\VersionCommand;
use SmileCore\Foundation\Version;
use Symfony\Component\Console\Application as SymfonyApplication;

/**
 * The `smile` console application.
 *
 * Only implemented commands are registered. Commands planned for later phases are not
 * registered at all (blueprint §7.1), so `smile list` never advertises missing features.
 */
final class Application extends SymfonyApplication
{
    public function __construct()
    {
        parent::__construct('SmileCore', Version::current());

        $this->addCommands([
            new VersionCommand(),
            new DoctorCommand(),
            new NewCommand(),
            new RouteListCommand(),
            new RouteCacheCommand(),
            new RouteClearCommand(),
            new StorageLinkCommand(),
            new ThemeListCommand(),
            new ThemeCurrentCommand(),
            new ThemeInstallCommand(),
            new ThemeUseCommand(),
            new ThemeUpdateCommand(),
            new ThemeRemoveCommand(),
            new ThemeCustomizeCommand(),
            new ThemePreviewCommand(),
            new ServeCommand(),
            new BakeCommand(),
            new AuthInstallCommand(),
            new CacheClearCommand(),
            new ConfigCacheCommand(),
            new ConfigClearCommand(),
            new LogRotateCommand(),
            new BenchmarkCommand(),
            new MakeRoleCommand(),
            new MakePermissionCommand(),
            new RoleGrantCommand(),
            new RoleAssignCommand(),
            new UserRolesCommand(),
            new MakeModelCommand(),
            new MakeControllerCommand(),
            new MakeRequestCommand(),
            new MakeMiddlewareCommand(),
            new MakeMigrationCommand(),
            new MakeSeederCommand(),
            new MakeFactoryCommand(),
            new MakeServiceCommand(),
            new MakeAdminCommand(),
            new MakeDashboardCommand(),
            new MakeJobCommand(),
            new QueueWorkCommand(),
            new QueueFailedCommand(),
            new QueueRetryCommand(),
            new ScheduleRunCommand(),
            new ApiDocsCommand(),
            new ApiTokenCommand(),
            new ApiTokenListCommand(),
            new ApiTokenRevokeCommand(),
            new MailTestCommand(),
            new TwoFactorResetCommand(),
            new ProxyCloudflareCommand(),
            new MigrateCommand(),
            new MigrateRollbackCommand(),
            new MigrateStatusCommand(),
            new DbBackupCommand(),
            new DbSeedCommand(),
            new DbShowCommand(),
            new MakeLandingCommand(),
            new MakeLandingPageCommand(),
            new LandingBuildCommand(),
            new LandingPreviewCommand(),
            new LandingExportCommand(),
            new LandingPublishCommand(),
            new LandingVersionsCommand(),
            new LandingRollbackCommand(),
        ]);
    }
}
