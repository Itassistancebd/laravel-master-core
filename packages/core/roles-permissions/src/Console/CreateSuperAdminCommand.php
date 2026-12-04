<?php

namespace MasterCore\RolesPermissions\Console;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;
use MasterCore\RolesPermissions\Actions\SuperAdminProvisioner;
use MasterCore\RolesPermissions\Support\HostUserModelResolver;

/** Create a host user and grant the protected Core Super Admin role from a local console. */
final class CreateSuperAdminCommand extends Command
{
    protected $signature = 'master-core:roles:create-super-admin';

    protected $description = 'Interactively create a host account and grant it the protected Core Super Admin role.';

    public function handle(HostUserModelResolver $models, SuperAdminProvisioner $provisioner): int
    {
        if (! $this->input->isInteractive() || $this->option('no-interaction')) {
            $this->error('Creating a Core Super Admin requires an interactive console.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Full name'));
        $email = mb_strtolower(trim((string) $this->ask('Email address')));
        $password = (string) $this->secret('New password (12+ characters, letters, mixed case and numbers)');
        $passwordConfirmation = (string) $this->secret('Confirm password');

        $model = $models->query()->getModel();
        $validation = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique($model->getTable(), 'email')],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);

        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $userClass = $models->modelClass();
        $userTable = $model->getTable();
        if (! Schema::hasColumn($userTable, 'is_active')) {
            $this->error("The configured host user table '{$userTable}' does not support the required active-account field.");

            return self::FAILURE;
        }

        $confirmation = 'CREATE CORE SUPER ADMIN FOR '.$email;
        $this->warn('This creates a new active account with full Core Super Admin access.');
        if ($this->ask('Type "'.$confirmation.'" to continue') !== $confirmation) {
            $this->warn('Confirmation did not match. No account or role was created.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($models, $provisioner, $userClass, $userTable, $name, $email, $password): void {
                // Include soft-deleted rows so the command never creates an ambiguous duplicate identity.
                $existing = $models->query();
                if (method_exists($existing->getModel(), 'trashed')) {
                    $existing->withTrashed();
                }

                if ($existing->where('email', $email)->lockForUpdate()->exists()) {
                    throw new \DomainException('An account with this email already exists, including in the trash.');
                }

                /** @var \Illuminate\Database\Eloquent\Model $user */
                $user = new $userClass;
                if ($user->getTable() !== $userTable) {
                    throw new \LogicException('The host user model changed during account creation.');
                }
                $user->forceFill([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($password),
                    'is_active' => true,
                ])->save();

                // Keep identity creation and role assignment atomic. The provisioner re-reads and locks the row.
                $provisioner->provision((string) $user->getKey());
                event('master-core.audit.record.v1', [[
                    'event_name' => 'user.created',
                    'actor' => null,
                    'subject' => $user,
                    'metadata' => ['changed_fields' => ['name', 'email', 'is_active']],
                ]]);
            });
        } catch (\DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (QueryException) {
            $this->error('The account could not be created. The email may already be in use or the host user schema may be incompatible.');

            return self::FAILURE;
        }

        $this->info('Core Super Admin account created. Sign in with the email and password entered in this console.');

        return self::SUCCESS;
    }
}
