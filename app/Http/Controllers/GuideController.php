<?php

namespace OGame\Http\Controllers;

use Illuminate\Support\Str;
use Illuminate\View\View;
use OGame\GameObjects\Models\Abstracts\GameObject;
use OGame\GameObjects\Models\UnitObject;
use OGame\Services\ObjectService;
use Throwable;

/**
 * Public game guide: every building, research, ship and defence with its real
 * costs, requirements and combat stats, read straight from the game definitions
 * so it can never drift from the game.
 *
 * Author: Josh Neufield (Archon Tech)
 */
class GuideController extends Controller
{
    public function index(): View
    {
        $sections = [
            'buildings' => [...ObjectService::getBuildingObjects(), ...ObjectService::getStationObjects()],
            'research' => ObjectService::getResearchObjects(),
            'ships' => [...ObjectService::getMilitaryShipObjects(), ...ObjectService::getCivilShipObjects()],
            'defence' => ObjectService::getDefenseObjects(),
        ];

        $entries = [];
        foreach ($sections as $key => $objects) {
            $entries[$key] = array_map(fn (GameObject $object): array => $this->describe($object), $objects);
        }

        return view('outgame.guide', ['sections' => $entries]);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(GameObject $object): array
    {
        $class = $object->class_name !== '' ? $object->class_name : Str::camel($object->machine_name);
        $image = file_exists(public_path('img/iron-armada/obj/' . $class . '.webp')) ? '/img/iron-armada/obj/' . $class . '.webp' : null;

        $requirements = [];
        foreach ($object->requirements as $requirement) {
            $requirements[] = ['name' => $this->title($requirement->object_machine_name), 'level' => $requirement->level];
        }

        $entry = [
            'id' => $object->machine_name,
            'title' => $object->title,
            'description' => $object->description,
            'image' => $image,
            'metal' => (int) $object->price->resources->metal->get(),
            'crystal' => (int) $object->price->resources->crystal->get(),
            'deuterium' => (int) $object->price->resources->deuterium->get(),
            'requirements' => $requirements,
            'stats' => null,
            'rapidfire' => [],
        ];

        if ($object instanceof UnitObject && isset($object->properties)) {
            $p = $object->properties;
            $entry['stats'] = [
                'attack' => $p->attack->rawValue,
                'shield' => $p->shield->rawValue,
                'structure' => $p->structural_integrity->rawValue,
                'speed' => $p->speed->rawValue,
                'capacity' => $p->capacity->rawValue,
            ];
            foreach ($object->rapidfire as $rapidfire) {
                $entry['rapidfire'][] = ['name' => $this->title($rapidfire->object_machine_name), 'amount' => $rapidfire->amount];
            }
        }

        return $entry;
    }

    private function title(string $machineName): string
    {
        try {
            return ObjectService::getObjectByMachineName($machineName)->title;
        } catch (Throwable) {
            return Str::headline($machineName);
        }
    }
}
