<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\BaseModuleModel;
use App\Models\IsometricDrawing;
use App\Models\PhotoApproval;
use App\Models\SkData;
use App\Models\SrData;
use App\Support\Modules\InputModuleRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * What the create and edit pages of an input module (SK, SR, Gas In) show, as plain
 * arrays for modules/RecordCreate.vue and modules/RecordEdit.vue. Same content as the
 * old Blade create / edit pages; saving still goes through the JSON endpoints of the
 * *DataController classes (store, update, photos/draft), which the mobile app uses too.
 */
class ModuleFormService
{
    public function __construct(
        private readonly BaSignatureService $signatures,
        private readonly ModuleOfficerService $officers,
        private readonly SkConversionService $conversions,
    ) {}

    /** @return array<string, mixed> */
    public function create(string $module, string $reffId): array
    {
        $form = InputModuleRegistry::form($module);

        return [
            'module' => $this->module($module),
            'materials' => $form['materials'],
            'photo_slots' => $this->photoSlots($module),
            'reff_id' => mb_substr(trim($reffId), 0, 50),
            'isometric' => $form['isometric'] ? $this->isometric($module, null, ['locked' => false, 'message' => null]) : null,
            'isometric_sources' => $form['isometric'] ? $this->isometricSources() : [],
            'tapping_options' => $module === 'sr' ? SrData::JENIS_TAPPING_OPTIONS : [],
        ];
    }

    /** @return array<string, mixed> */
    public function edit(string $module, Model $record): array
    {
        $record->loadMissing(['photoApprovals', 'createdBy']);

        $list = InputModuleRegistry::get($module);
        $form = InputModuleRegistry::form($module);
        $reffId = (string) $record->reff_id_pelanggan;
        $photos = $record->photoApprovals->keyBy('photo_field_name');
        $date = $record->{$list['date_column']};
        $materialLock = $this->lock($reffId, $form['material_lock']);

        $values = [];
        foreach ([...array_column($form['materials'], 'field'), ...$form['fields']] as $field) {
            $values[$field] = $record->{$field};
        }

        return [
            'module' => $this->module($module),
            'materials' => $form['materials'],
            'photo_slots' => array_map(fn (array $slot) => [
                ...$slot,
                'photo' => $this->storedPhoto($photos->get($slot['field'])),
            ], $this->photoSlots($module)),
            'record' => [
                'id' => $record->id,
                'reff_id_pelanggan' => $reffId,
                'status' => (string) ($record->module_status ?? $record->status ?? 'draft'),
                'date' => $date?->format('Y-m-d') ?? '',
                'created_by' => $record->created_by,
                'created_by_name' => $this->officers->label($record->createdBy),
                'values' => $values,
            ],
            // Accounts of the customer's project; null unless a super admin may change the officer.
            'officers' => $this->officers->optionsFor(auth()->user(), $reffId),
            'material_lock' => $materialLock,
            // SK only: conversion appliances of the customer's project with the counts (locked like the materials).
            'conversion_items' => $record instanceof SkData ? $this->conversions->formItems($reffId, $record) : [],
            'isometric' => $form['isometric']
                ? $this->isometric($module, $this->drawing($reffId, $module), $this->lock($reffId, $form['iso_lock']))
                : null,
            'isometric_sources' => $form['isometric'] ? $this->isometricSources() : [],
            'tapping_options' => $module === 'sr' ? SrData::JENIS_TAPPING_OPTIONS : [],
        ];
    }

    /** @return array<string, mixed> */
    private function module(string $module): array
    {
        $list = InputModuleRegistry::get($module);
        $detail = InputModuleRegistry::detail($module);

        return [
            'key' => $module,
            'label' => $detail['label'],
            'date_label' => $list['date_label'],
            'date_field' => $list['date_column'],
            // Same bound as the before_or_equal rule, so a future date cannot be picked.
            'max_date' => BaseModuleModel::latestWorkDate(),
            // Record URLs are index_url/{id}, index_url/{id}/photos/draft.
            'index_url' => route("{$list['route']}.index"),
            'store_url' => route("{$list['route']}.store"),
            'validate_reff_url' => route('customers.validate-reff', ['reffId' => '__REFF__']),
        ];
    }

    /**
     * Photo slots of config('jars_photos'), in config order.
     *
     * @return list<array{field: string, label: string, accept: list<string>}>
     */
    private function photoSlots(string $module): array
    {
        $key = InputModuleRegistry::get($module)['photo_key'];
        $slots = [];

        foreach ((array) config("jars_photos.modules.{$key}.slots", []) as $field => $rule) {
            $slots[] = [
                'field' => (string) $field,
                'label' => (string) ($rule['label'] ?? $field),
                'accept' => array_values((array) ($rule['accept'] ?? ['image/*'])),
            ];
        }

        return $slots;
    }

    /** @return array{photo_url: string, thumb_url: string, photo_status: ?string, created_at: ?string}|null */
    private function storedPhoto(?PhotoApproval $photo): ?array
    {
        if (! $photo?->photo_url) {
            return null;
        }

        return [
            'photo_url' => $photo->photo_url,
            'thumb_url' => (string) app(PhotoThumbnailService::class)->url($photo),
            'photo_status' => $photo->photo_status,
            'created_at' => $photo->created_at?->toIso8601String(),
        ];
    }

    /**
     * Choices of where the SK / SR isometric comes from (HasIsometricSource).
     *
     * @return list<array{value: string, title: string}>
     */
    private function isometricSources(): array
    {
        return array_map(
            fn (string $value, string $title) => ['value' => $value, 'title' => $title],
            array_keys(SkData::ISO_SOURCES),
            SkData::ISO_SOURCES,
        );
    }

    private function drawing(string $reffId, string $module): ?IsometricDrawing
    {
        return IsometricDrawing::where('reff_id_pelanggan', $reffId)->where('module_name', $module)->first();
    }

    /**
     * Isometric editor settings (was the props of components/isometric-editor.blade.php).
     *
     * @param  array{locked: bool, message: ?string}  $lock
     * @return array<string, mixed>
     */
    private function isometric(string $module, ?IsometricDrawing $drawing, array $lock): array
    {
        $json = $drawing?->drawing_json;

        return [
            'specs' => AppSetting::getIsometricAsmeSpecs(),
            'drawing' => $drawing ? [
                'nodes' => $json['nodes'] ?? [],
                'segments' => $json['segments'] ?? [],
                'north_angle' => (int) ($drawing->north_angle ?? 0),
                'notes' => (string) ($drawing->notes ?? ''),
                'revision' => (string) ($drawing->revision ?? '0'),
                'drawing_number' => (string) ($drawing->drawing_number ?? ''),
                'line_number' => (string) ($json['line_number'] ?? ''),
                'spool_number' => (string) ($json['spool_number'] ?? 'SP-001'),
            ] : null,
            'locked' => $lock['locked'],
            'lock_reason' => (string) ($lock['message'] ?? ''),
        ];
    }

    /**
     * @param  list<string>  $types
     * @return array{locked: bool, message: ?string}
     */
    private function lock(string $reffId, array $types): array
    {
        $status = $this->signatures->getEditLockStatus($reffId, $types);

        return ['locked' => (bool) $status['locked'], 'message' => $status['message'] ?? null];
    }
}
