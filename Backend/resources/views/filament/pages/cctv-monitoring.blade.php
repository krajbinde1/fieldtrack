<x-filament-panels::page>
    @php $options = $this->options(); @endphp
    <div class="sn-admin-dash sn-cctv-page">
        <section class="sn-admin-filters" aria-label="CCTV filters">
            <label>
                <span>Project</span>
                <select wire:model.live="projectId">
                    <option value="">All Projects</option>
                    @foreach ($options['projects'] as $project)
                        <option value="{{ $project['id'] }}">{{ $project['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span>Center</span>
                <select wire:model.live="centerId">
                    <option value="">Select Center</option>
                    @foreach ($options['centers'] as $center)
                        <option value="{{ $center['id'] }}">{{ $center['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <div class="sn-cctv-grid-options" role="group" aria-label="Camera grid layout">
                @foreach ([4, 9, 16] as $size)
                    <button type="button" class="{{ $grid === $size ? 'is-active' : '' }}" wire:click="setGrid({{ $size }})">{{ $size }}</button>
                @endforeach
            </div>
        </section>

        <div class="sn-cctv-grid sn-cctv-grid--{{ $grid }}">
            @for ($i = 0; $i < $grid; $i++)
                <div class="sn-cctv-tile" aria-hidden="true"></div>
            @endfor
        </div>

        <div class="sn-cctv-empty">
            <span class="sn-admin-kpi-icon" aria-hidden="true">
                @include('filament.widgets.partials.admin-kpi-icon', ['icon' => 'cctv'])
            </span>
            <h2>CCTV cameras are not configured for this center.</h2>
            <p>Camera integration will be available in a future update.</p>
        </div>
    </div>
</x-filament-panels::page>
