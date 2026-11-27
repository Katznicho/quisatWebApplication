<?php

namespace App\Livewire\SchoolManagement;

use App\Livewire\Concerns\RecordsAdminFeePayment;
use App\Models\Fee;
use App\Models\Student;
use App\Services\FeeInvoiceService;
use App\Services\FeeParentNotificationService;
use App\Support\TenantScope;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use App\Models\ClassRoom;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\CreateAction;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class FeeManagement extends Component implements HasForms, HasTable
{
    use InteractsWithForms;
    use InteractsWithTable;
    use \App\Livewire\Concerns\DownloadsTableDocuments;
    use RecordsAdminFeePayment;

    private function businessId(): ?int
    {
        return TenantScope::businessId();
    }

    private function studentOptions(): array
    {
        $businessId = $this->businessId();

        return Student::query()
            ->when($businessId, fn (Builder $q) => $q->where('business_id', $businessId))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->mapWithKeys(fn (Student $student) => [
                $student->id => trim("{$student->first_name} {$student->last_name} ({$student->student_id})"),
            ])
            ->all();
    }

    private function classRoomOptions(): array
    {
        $businessId = $this->businessId();

        return ClassRoom::query()
            ->when($businessId, fn (Builder $q) => $q->where('business_id', $businessId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function classLevel(?ClassRoom $classRoom): ?string
    {
        $name = trim((string) ($classRoom?->name ?? ''));
        if ($name === '') {
            return null;
        }
        if (preg_match('/^(.+?\d+[A-Za-z]*)\b/u', $name, $matches)) {
            return trim($matches[1]);
        }
        $parts = preg_split('/\s+/', $name) ?: [$name];

        return $parts[0] ?? $name;
    }

    private function levelOptions(): array
    {
        $levels = [];
        foreach ($this->classRoomOptions() as $id => $name) {
            $room = new ClassRoom(['name' => $name]);
            $room->id = $id;
            $level = $this->classLevel($room);
            if ($level) {
                $levels[$level] = $level;
            }
        }
        ksort($levels);

        return $levels;
    }

    private function eligibleStudentIds(array $data): array
    {
        $businessId = $this->businessId();
        $applies = $data['applies_to'] ?? 'student';

        if ($applies === 'class') {
            $classIds = array_filter((array) ($data['class_room_ids'] ?? []));

            return Student::query()
                ->when($businessId, fn (Builder $q) => $q->where('business_id', $businessId))
                ->whereIn('class_room_id', $classIds)
                ->pluck('id')
                ->all();
        }

        if ($applies === 'level') {
            $level = trim((string) ($data['level'] ?? ''));
            $classIds = [];
            foreach (ClassRoom::query()->when($businessId, fn (Builder $q) => $q->where('business_id', $businessId))->get() as $room) {
                if ($this->classLevel($room) === $level) {
                    $classIds[] = $room->id;
                }
            }

            return Student::query()
                ->when($businessId, fn (Builder $q) => $q->where('business_id', $businessId))
                ->whereIn('class_room_id', $classIds)
                ->pluck('id')
                ->all();
        }

        $studentId = (int) ($data['student_id'] ?? 0);

        return $studentId > 0 ? [$studentId] : [];
    }

    private function feeAlreadyExists(int $studentId, array $data): bool
    {
        return Fee::query()
            ->where('student_id', $studentId)
            ->whereNull('clinic_patient_id')
            ->where('fee_type', trim((string) ($data['fee_type'] ?? '')))
            ->where('term_label', trim((string) ($data['term_label'] ?? '')) ?: null)
            ->exists();
    }

    private function collectionMethodOptions(): array
    {
        return Fee::collectionMethodOptions();
    }

    private function feeFormSchema(bool $creating = true): array
    {
        return [
            ...($creating ? [
                Radio::make('applies_to')
                    ->label('Fee applies to')
                    ->options([
                        'student' => 'Individual student',
                        'class' => 'Class',
                        'level' => 'Level',
                    ])
                    ->default('student')
                    ->inline()
                    ->live(),
            ] : []),
            Select::make('student_id')
                ->label('Student')
                ->options(fn () => $this->studentOptions())
                ->searchable()
                ->required(fn (Get $get) => ! $creating || ($get('applies_to') ?? 'student') === 'student')
                ->visible(fn (Get $get) => ! $creating || ($get('applies_to') ?? 'student') === 'student'),
            CheckboxList::make('class_room_ids')
                ->label('Classes')
                ->options(fn () => $this->classRoomOptions())
                ->columns(2)
                ->required(fn (Get $get) => $creating && ($get('applies_to') ?? 'student') === 'class')
                ->visible(fn (Get $get) => $creating && ($get('applies_to') ?? 'student') === 'class')
                ->dehydrated(fn (Get $get) => $creating && ($get('applies_to') ?? 'student') === 'class'),
            Select::make('level')
                ->label('Level')
                ->options(fn () => $this->levelOptions())
                ->required(fn (Get $get) => $creating && ($get('applies_to') ?? 'student') === 'level')
                ->visible(fn (Get $get) => $creating && ($get('applies_to') ?? 'student') === 'level')
                ->dehydrated(fn (Get $get) => $creating && ($get('applies_to') ?? 'student') === 'level'),
            Placeholder::make('eligible_preview')
                ->label('Eligible students')
                ->content(function (Get $get) use ($creating) {
                    if (! $creating) {
                        return '';
                    }
                    $count = count($this->eligibleStudentIds([
                        'applies_to' => $get('applies_to') ?? 'student',
                        'student_id' => $get('student_id'),
                        'class_room_ids' => $get('class_room_ids') ?? [],
                        'level' => $get('level'),
                    ]));
                    $amount = (float) ($get('amount') ?? 0);
                    $currency = TenantScope::displayCurrency();

                    return $count.' eligible student'.($count === 1 ? '' : 's')
                        .($amount > 0 ? ' · '.$currency.' '.number_format($amount, 0).' each' : '');
                })
                ->visible(fn () => $creating),
            TextInput::make('term_label')
                ->label('Term')
                ->maxLength(255)
                ->placeholder('e.g. Term 1 2026')
                ->helperText('Type the term or billing period. This is not a dropdown.'),
            TextInput::make('fee_type')
                ->label('Fee / bill type')
                ->required()
                ->maxLength(255)
                ->placeholder('e.g. Tuition, Uniform, Exam fee')
                ->datalist([
                    'Tuition',
                    'Library',
                    'Transport',
                    'Laboratory',
                    'Sports',
                    'Uniform',
                    'Exam fee',
                    'Development fee',
                    'Other',
                ]),
            TextInput::make('amount')
                ->label('Amount per student')
                ->numeric()
                ->prefix(fn () => TenantScope::displayCurrency())
                ->required()
                ->minValue(0)
                ->placeholder('Enter amount'),
            DatePicker::make('due_date')
                ->required(),
            Select::make('collection_method')
                ->label('Payment method')
                ->options(fn () => $this->collectionMethodOptions())
                ->required()
                ->live()
                ->helperText('The parent will see only this method on the bill.'),
            Textarea::make('payment_instructions')
                ->label('Payment instructions')
                ->placeholder('Shown to the parent on this bill, e.g. pay at the school bank or use the SchoolPay number below.')
                ->rows(3),
            TextInput::make('external_student_code')
                ->label('Student payment number')
                ->maxLength(255)
                ->placeholder('SchoolPay / SurePay number for this child')
                ->helperText('For class or level billing, each child uses their own student ID unless you set a number here.')
                ->visible(fn (Get $get) => in_array($get('collection_method'), ['school_pay', 'sure_pay'], true)),
            Textarea::make('notes')
                ->placeholder('Internal notes')
                ->rows(2),
        ];
    }

    private function normalizeShared(array $data): array
    {
        $data['fee_type'] = trim((string) ($data['fee_type'] ?? ''));
        $data['term_label'] = trim((string) ($data['term_label'] ?? '')) ?: null;
        $data['collection_method'] = $data['collection_method'] ?: null;
        $data['payment_instructions'] = trim((string) ($data['payment_instructions'] ?? '')) ?: null;
        $data['external_student_code'] = trim((string) ($data['external_student_code'] ?? '')) ?: null;
        $data['external_payment_system'] = in_array($data['collection_method'], ['school_pay', 'sure_pay', 'other'], true)
            ? $data['collection_method']
            : null;
        unset($data['term_id'], $data['payment_status'], $data['payment_date'], $data['receipt_number'], $data['payment_method'], $data['applies_to'], $data['class_room_ids'], $data['level']);

        if (! TenantScope::isSuperAdmin()) {
            $data['business_id'] = TenantScope::businessId();
        } elseif (empty($data['business_id']) && ! empty($data['student_id'])) {
            $student = Student::find($data['student_id']);
            $data['business_id'] = $student?->business_id;
        }

        return $data;
    }

    private function normalizeCreateData(array $data): array
    {
        $data = $this->normalizeShared($data);
        $amount = (float) ($data['amount'] ?? 0);
        $data['amount_paid'] = 0;
        $data['balance'] = $amount;
        $data['payment_status'] = 'pending';
        $data['payment_date'] = null;
        $data['receipt_number'] = null;
        $data['payment_method'] = null;

        return $data;
    }

    private function normalizeEditData(array $data, Fee $record): array
    {
        $data = $this->normalizeShared($data);
        $amount = (float) ($data['amount'] ?? $record->amount);
        $data['balance'] = max($amount - (float) $record->amount_paid, 0);

        return $data;
    }

    /**
     * @return array<int, Fee>
     */
    private function publishFees(array $data): array
    {
        $studentIds = $this->eligibleStudentIds($data);
        if ($studentIds === []) {
            throw ValidationException::withMessages([
                'applies_to' => 'Select a student, class, or level with enrolled children.',
            ]);
        }

        $created = [];
        $skipped = 0;
        foreach ($studentIds as $studentId) {
            if ($this->feeAlreadyExists((int) $studentId, $data)) {
                $skipped++;
                continue;
            }

            $row = $this->normalizeCreateData(array_merge($data, ['student_id' => $studentId]));
            if (empty($row['external_student_code'])) {
                $row['external_student_code'] = Student::query()->find($studentId)?->student_id;
            }
            $fee = Fee::create($row);

            try {
                app(FeeInvoiceService::class)->generate($fee);
            } catch (\Throwable $e) {
                report($e);
            }

            try {
                app(FeeParentNotificationService::class)->notifyCreated($fee);
            } catch (\Throwable $e) {
                report($e);
            }

            $created[] = $fee;
        }

        if ($created === []) {
            throw ValidationException::withMessages([
                'fee_type' => $skipped > 0
                    ? 'Those bills already exist for this fee type and term.'
                    : 'No bills were created.',
            ]);
        }

        Notification::make()
            ->title(count($created) === 1 ? 'Fee created successfully.' : count($created).' bills published.')
            ->body($skipped > 0 ? $skipped.' existing bill'.($skipped === 1 ? '' : 's').' skipped.' : null)
            ->success()
            ->send();

        return $created;
    }

    public function stats(): array
    {
        $query = Fee::query()->whereNotNull('student_id')->whereNull('clinic_patient_id');
        TenantScope::apply($query);
        $fees = $query->get();

        return [
            'billed' => (float) $fees->sum('amount'),
            'paid' => (float) $fees->sum('amount_paid'),
            'pending' => (float) $fees->sum(fn (Fee $fee) => max($fee->remainingBalance(), 0)),
            'arrears' => (float) $fees->sum(fn (Fee $fee) => $fee->arrears()),
            'credits' => (float) $fees->sum(fn (Fee $fee) => $fee->credit()),
        ];
    }

    public function table(Table $table): Table
    {
        $query = Fee::query()
            ->with(['student.parentGuardian', 'student.classRoom', 'term', 'payments'])
            ->whereNotNull('student_id')
            ->whereNull('clinic_patient_id');
        TenantScope::apply($query);

        return $table
            ->query($query)
            ->columns([
                Tables\Columns\TextColumn::make('student.classRoom.name')
                    ->label($this->classGroupLabel())
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('student.first_name')
                    ->label('Student')
                    ->formatStateUsing(fn ($state, Fee $record) => trim(
                        ($record->student?->first_name ?? '').' '.($record->student?->last_name ?? '')
                    ))
                    ->searchable(['students.first_name', 'students.last_name', 'students.student_id'])
                    ->sortable(),
                Tables\Columns\TextColumn::make('student.parentGuardian.first_name')
                    ->label('Parent')
                    ->formatStateUsing(fn ($state, Fee $record) => $record->student?->parentGuardian?->full_name)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('term_label')
                    ->label('Term')
                    ->formatStateUsing(fn ($state, Fee $record) => $record->displayTerm() ?: '—')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('fee_type')
                    ->label('Type')
                    ->badge()
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('amount')
                    ->formatStateUsing(fn ($state) => TenantScope::displayCurrency().' '.number_format((float) $state, 0))
                    ->sortable(),
                Tables\Columns\TextColumn::make('amount_paid')
                    ->formatStateUsing(fn ($state) => TenantScope::displayCurrency().' '.number_format((float) $state, 0))
                    ->sortable(),
                Tables\Columns\TextColumn::make('balance')
                    ->formatStateUsing(fn ($state) => TenantScope::displayCurrency().' '.number_format((float) $state, 0))
                    ->sortable(),
                Tables\Columns\TextColumn::make('due_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('payment_date')
                    ->label('Paid on')
                    ->date()
                    ->toggleable(),
                Tables\Columns\BadgeColumn::make('payment_status')
                    ->colors([
                        'warning' => 'pending',
                        'info' => 'partial',
                        'success' => 'paid',
                        'danger' => 'overdue',
                        'secondary' => 'waived',
                    ]),
                Tables\Columns\TextColumn::make('collection_method')
                    ->label('Pay with')
                    ->formatStateUsing(fn ($state, Fee $record) => $record->collectionMethodLabel())
                    ->toggleable(),
                Tables\Columns\TextColumn::make('payment_method')
                    ->label('Paid via')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('receipt_number')
                    ->label('Receipt')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('external_student_code')
                    ->label('External ID')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                $this->classGroupWhereHasFilter('student'),
                Filter::make('due_date')
                    ->form([
                        DatePicker::make('from')->label('Due from'),
                        DatePicker::make('until')->label('Due until'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $inner, $date) => $inner->whereDate('due_date', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $inner, $date) => $inner->whereDate('due_date', '<=', $date));
                    }),
                SelectFilter::make('payment_status')
                    ->options([
                        'pending' => 'Pending',
                        'partial' => 'Partial',
                        'overdue' => 'Overdue / arrears',
                        'paid' => 'Paid',
                        'waived' => 'Waived',
                    ]),
                SelectFilter::make('payment_method')
                    ->options([
                        'mobile_money' => 'MarzPay mobile money',
                        'card' => 'MarzPay card',
                        'cash' => 'Cash',
                        'other' => 'Other / attached proof',
                    ]),
                SelectFilter::make('collection_method')
                    ->label('Payment method')
                    ->options(Fee::collectionMethodOptions()),
                Filter::make('pending_receipts')
                    ->label('Receipts awaiting confirmation')
                    ->query(fn (Builder $query) => $query->whereHas(
                        'payments',
                        fn (Builder $inner) => $inner->where('status', 'pending_verification')
                    )),
                TrashedFilter::make(),
            ])
            ->actions([
                $this->recordPaymentAction(),
                Action::make('confirm_receipt')
                    ->label('Confirm receipt')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Fee $record) => $record->payments->contains(
                        fn ($payment) => $payment->status === 'pending_verification'
                    ))
                    ->requiresConfirmation()
                    ->modalHeading('Confirm uploaded receipt')
                    ->modalDescription('This marks the parent receipt as paid. The bill stays unpaid until you confirm.')
                    ->action(function (Fee $record): void {
                        $record->confirmPendingProofs();
                        Notification::make()
                            ->title('Receipt confirmed. The parent bill is updated.')
                            ->success()
                            ->send();
                    }),
                Action::make('view_proof')
                    ->label('Receipts')
                    ->icon('heroicon-o-photo')
                    ->visible(fn (Fee $record) => $record->payments->contains(fn ($p) => filled($p->proof_url) || filled($p->receipt_number)))
                    ->modalHeading('Payments & attached receipts')
                    ->modalContent(fn (Fee $record): View => view('fees.payment-proofs', ['fee' => $record->load('payments')]))
                    ->modalSubmitAction(false),
                EditAction::make()
                    ->modalHeading('Edit Fee')
                    ->form($this->feeFormSchema(false))
                    ->mutateFormDataUsing(fn (array $data, Fee $record): array => $this->normalizeEditData($data, $record))
                    ->successNotificationTitle('Fee updated successfully.'),
                DeleteAction::make()
                    ->modalHeading('Delete Fee')
                    ->successNotificationTitle('Fee deleted successfully (soft).'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\ForceDeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ])
            ->headerActions([
                ...$this->tableDocumentActions('Fees'),
                CreateAction::make()
                    ->label('Add Fee')
                    ->modalHeading('Add New Fee')
                    ->form($this->feeFormSchema())
                    ->using(function (array $data): Fee {
                        return $this->publishFees($data)[0];
                    })
                    ->createAnother(false)
                    ->successNotification(null),
                Tables\Actions\ActionGroup::make([
                    Action::make('csv_payments')
                        ->label('All payments · CSV')
                        ->url(fn () => route('school-management.fees.report.csv', ['type' => 'payments']))
                        ->openUrlInNewTab(),
                    Action::make('pdf_payments')
                        ->label('All payments · PDF')
                        ->url(fn () => route('school-management.fees.report.pdf', ['type' => 'payments']))
                        ->openUrlInNewTab(),
                    Action::make('csv_pending')
                        ->label('Pending / arrears · CSV')
                        ->url(fn () => route('school-management.fees.report.csv', ['type' => 'pending']))
                        ->openUrlInNewTab(),
                    Action::make('pdf_pending')
                        ->label('Pending / arrears · PDF')
                        ->url(fn () => route('school-management.fees.report.pdf', ['type' => 'pending']))
                        ->openUrlInNewTab(),
                    Action::make('csv_methods')
                        ->label('By method · CSV')
                        ->url(fn () => route('school-management.fees.report.csv', ['type' => 'methods']))
                        ->openUrlInNewTab(),
                    Action::make('pdf_methods')
                        ->label('By method · PDF')
                        ->url(fn () => route('school-management.fees.report.pdf', ['type' => 'methods']))
                        ->openUrlInNewTab(),
                    Action::make('csv_recent')
                        ->label('Recent payments · CSV')
                        ->url(fn () => route('school-management.fees.report.csv', ['type' => 'recent']))
                        ->openUrlInNewTab(),
                    Action::make('pdf_recent')
                        ->label('Recent payments · PDF')
                        ->url(fn () => route('school-management.fees.report.pdf', ['type' => 'recent']))
                        ->openUrlInNewTab(),
                ])
                    ->label('Download / print reports')
                    ->icon('heroicon-o-document-arrow-down')
                    ->button(),
            ]);
    }

    public function render(): View
    {
        return view('livewire.school-management.fee-management', [
            'stats' => $this->stats(),
            'currency' => TenantScope::displayCurrency(),
        ]);
    }
}
