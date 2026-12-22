<?php

declare(strict_types=1);

namespace Yajra\DataTables;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;
use Yajra\DataTables\Concerns\WithCreateAction;
use Yajra\DataTables\Concerns\WithEditAction;
use Yajra\DataTables\Concerns\WithRemoveAction;

/**
 * @template TModel of Model
 */
abstract class DataTablesEditor
{
    use Concerns\WithForceDeleteAction;
    use Concerns\WithReadAction;
    use Concerns\WithRestoreAction;
    use Concerns\WithUploadAction;
    use ValidatesRequests;

    /** @use WithCreateAction<TModel> */
    use WithCreateAction;

    /** @use WithEditAction<TModel> */
    use WithEditAction;

    /** @use WithRemoveAction<TModel> */
    use WithRemoveAction;

    private const BUILT_IN_ACTIONS = [
        'create',
        'edit',
        'remove',
        'upload',
        'forceDelete',
        'restore',
        'read',
    ];

    /**
     * Action performed by the editor.
     */
    protected ?string $action = null;

    /**
     * Allowed dataTables editor actions.
     *
     * @var string[]
     */
    protected array $actions = self::BUILT_IN_ACTIONS;

    /**
     * List of custom editor actions.
     *
     * @var array<array-key, string|class-string>
     */
    protected array $customActions = [];

    /**
     * Optional policy for this editor only.
     *
     * @var class-string|null
     */
    protected ?string $policy = null;

    /**
     * Override an action with a Laravel ability, true (allow) or false (deny).
     * Unlisted actions use the editor policy when set, otherwise they are allowed.
     *
     * @var array<string, bool|string>
     */
    protected array $actionPermissions = [];

    private bool $permissionChecked = false;

    /**
     * @var null|class-string<TModel>|TModel
     */
    protected $model = null;

    /**
     * Indicates if all mass assignment is enabled on model.
     */
    protected bool $unguarded = false;

    /**
     * Upload directory relative to storage path.
     */
    protected string $uploadDir = 'editor';

    /**
     * Flag to force delete a model.
     */
    protected bool $forceDeleting = false;

    /**
     * Flag to restore a model from deleted state.
     */
    protected bool $restoring = false;

    /**
     * Filesystem disk config to use for upload.
     */
    protected string $disk = 'public';

    /**
     * Current request data that is being processed.
     */
    protected array $currentData = [];

    public function __invoke(): JsonResponse
    {
        return $this->process();
    }

    /**
     * Process dataTables editor action request.
     */
    public function process(?Request $request = null): JsonResponse
    {
        $this->permissionChecked = false;
        $request ??= request();
        $this->action = $request->get('action');

        throw_unless(
            $this->action !== null && $this->isValidAction($request),
            DataTablesEditorException::class,
            'Invalid action requested!'
        );

        try {
            // Reject disabled actions before any lookup, including empty batches.
            $disabled = ($this->actionPermissions[$this->action] ?? true) === false;
            if ($disabled || ! in_array($this->action, self::BUILT_IN_ACTIONS, true)) {
                $this->authorizeAction($this->action);
            }

            if (method_exists($this, $this->action)) {
                return $this->{$this->action}($request);
            }

            // @phpstan-ignore-next-line  method.nonObject
            return resolve($this->customActions[$this->action], ['editor' => $this])->handle($request);
        } catch (Throwable $exception) {
            if ($this->permissionChecked) {
                if ($exception instanceof AuthenticationException) {
                    throw $exception;
                }

                if ($exception instanceof AuthorizationException) {
                    $message = $exception->getMessage() ?: 'This action is unauthorized.';

                    return $this->toJson([], [], e($message))
                        ->setStatusCode($exception->status() ?? JsonResponse::HTTP_FORBIDDEN);
                }
            }

            $error = config('app.debug')
                ? '<strong>Server Error:</strong> '.$exception->getMessage()
                : $this->getUseFriendlyErrorMessage();

            app('log')->error($exception);

            return $this->toJson([], [], $error);
        }
    }

    public function isValidAction(Request $request): bool
    {
        $validActions = $this->actions;
        foreach ($this->customActions as $key => $action) {
            $validActions[] = is_numeric($key) ? $action : $key;
        }

        return in_array($this->action, $validActions)
            && $request->get('action')
            && is_string($request->get('action'));
    }

    public function getUseFriendlyErrorMessage(): string
    {
        return 'An error occurs while processing your request.';
    }

    /**
     * Display success data in dataTables editor format.
     */
    public function toJson(array $data, array $errors = [], string|array $error = ''): JsonResponse
    {
        $code = 200;

        $response = [
            'action' => $this->action,
            'data' => $data,
        ];

        if ($error) {
            $code = 400;
            $response['error'] = '<div class="DTE_Form_Error_Item">'.implode('</div><br class="DTE_Form_Error_Separator" /><div>', (array) $error).'</div>';
        }

        if ($errors) {
            $code = 422;
            $response['fieldErrors'] = $errors;
        }

        return new JsonResponse($response, $code);
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [];
    }

    /**
     * Get dataTables model.
     *
     * @return class-string<TModel>|TModel|null
     */
    public function getModel(): Model|string|null
    {
        return $this->model;
    }

    /**
     * Set the dataTables model on runtime.
     *
     * @param  class-string<TModel>|TModel  $model
     */
    public function setModel(Model|string $model): static
    {
        $this->model = $model;

        return $this;
    }

    /**
     * Authorize a row, the configured model class, or a standalone ability.
     *
     * @param  TModel|null  $model
     *
     * @throws AuthorizationException
     */
    protected function authorizeAction(string $action, ?Model $model = null, array $data = []): void
    {
        $permission = $this->actionPermissions[$action] ?? $this->defaultActionPermission($action);
        if ($permission === true) {
            return;
        }

        $this->permissionChecked = true;

        if ($permission === false) {
            throw new AuthorizationException;
        }

        $subject = $model ?? $this->getModel();
        if ($model === null && $subject instanceof Model) {
            $subject = $subject::class;
        }

        $gate = app(Gate::class);
        if ($this->policy !== null) {
            // Keep the current user resolver and hooks without changing the application's policy.
            $gate = clone $gate;
            $subject ??= static::class;
            $gate->policy($subject instanceof Model ? $subject::class : $subject, $this->policy);

            // Laravel falls back to a named gate when a policy method is missing.
            // Only explicit ability mappings should opt into that fallback.
            if (! isset($this->actionPermissions[$action]) && $gate->has($permission)) {
                $gate->define($permission, static fn (): bool => false);
            }
        }

        $gate->authorize($permission, $subject ?? []);
    }

    private function defaultActionPermission(string $action): bool|string
    {
        if ($this->policy === null) {
            return true;
        }

        return match ($action) {
            'read' => 'view',
            'edit' => 'update',
            'remove' => 'delete',
            default => $action,
        };
    }

    /**
     * Get validation messages.
     */
    protected function messages(): array
    {
        return [];
    }

    public function formatErrors(Validator $validator): array
    {
        $errors = [];

        collect($validator->errors())->each(function ($error, $key) use (&$errors) {
            $errors[] = [
                'name' => $key,
                'status' => $error[0],
            ];
        });

        return $errors;
    }

    /**
     * Get eloquent builder of the model.
     *
     * @return Builder<TModel>
     */
    protected function getBuilder(): Builder
    {
        $model = $this->resolveModel();

        if (in_array(SoftDeletes::class, class_uses($model))) {
            // @phpstan-ignore-next-line
            return $model->newQuery()->withTrashed();
        }

        return $model->newQuery();
    }

    /**
     * Resolve model to used.
     *
     * @return TModel
     */
    protected function resolveModel(): Model
    {
        if (is_null($this->model)) {
            throw new DataTablesEditorException('Model not set.');
        }

        if (is_string($this->model)) {
            $this->model = new $this->model;
        }

        $this->model->unguard($this->unguarded);

        return $this->model;
    }

    /**
     * Set model unguarded state.
     */
    public function unguard(bool $state = true): static
    {
        $this->unguarded = $state;

        return $this;
    }

    public function dataFromRequest(Request $request): array
    {
        return (array) $request->get('data');
    }

    /**
     * @param  TModel  $model
     */
    public function saving(Model $model, array $data): array
    {
        return $data;
    }

    /**
     * @param  TModel  $model
     * @return TModel
     */
    public function saved(Model $model, array $data): Model
    {
        return $model;
    }
}
