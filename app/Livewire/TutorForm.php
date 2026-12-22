<?php

namespace App\Livewire;

use App\Models\City;
use App\Models\State;
use App\Models\Tutor;
use App\Services\Cep\CepService;
use Livewire\Attributes\On;
use Livewire\Component;

class TutorForm extends Component
{
    public $tutorId;
    public $name = '';
    public $birth_date = '';
    public $cpf = '';
    public $email = '';
    public $phone = '';
    public $address = '';
    public $number = '';
    public $neighborhood = '';
    public $complement = '';
    public $zipcode = '';
    public $state_id = '';
    public $city_id = '';
    public $whatsapp_opt_in = '';
    public $notify_email = true;
    public $notify_sms = false;
    public $portal_notify_marketing = false;
    public $states = [];
    public $cities = [];

    protected $rules = [
        'name' => 'required|string|max:255',
        'cpf' => 'nullable|cpf|unique:tutors,cpf',
        'email' => 'nullable|email|unique:tutors,email',
        'phone' => 'required',
        'address' => 'nullable|string',
        'number' => 'nullable|string|max:20',
        'neighborhood' => 'nullable|string|max:100',
        'complement' => 'nullable|string|max:100',
        'zipcode' => 'nullable|string|max:20',
        'state_id' => 'nullable|exists:states,id',
        'city_id' => 'nullable|exists:cities,id',
    ];

    public function mount($id = null)
    {
        $this->states = State::orderBy('name')->pluck('name', 'id')->toArray();
        if ($id) $this->load($id);
    }

    #[On('editTutor')]
    public function load($id)
    {
        $this->tutorId = $id;
        $tutor = Tutor::findOrFail($id);
        $this->name = $tutor->name;
        $this->birth_date = $tutor->birth_date ? $tutor->birth_date->format('Y-m-d') : '';
        $this->cpf = $tutor->cpf ?? '';
        $this->email = $tutor->email ?? '';
        $this->phone = $tutor->phone;
        $this->address = $tutor->address ?? '';
        $this->number = $tutor->number ?? '';
        $this->neighborhood = $tutor->neighborhood ?? '';
        $this->complement = $tutor->complement ?? '';
        $this->zipcode = $tutor->zipcode ?? '';
        $this->state_id = (string) ($tutor->state_id ?? '');
        $this->city_id = (string) ($tutor->city_id ?? '');
        $this->whatsapp_opt_in = $tutor->whatsapp_opt_in === null ? '' : ($tutor->whatsapp_opt_in ? '1' : '0');
        $this->notify_email = (bool) $tutor->notify_email;
        $this->notify_sms = (bool) $tutor->notify_sms;
        $this->portal_notify_marketing = (bool) $tutor->portal_notify_marketing;
        $this->loadCities();
    }

    #[On('resetForm')]
    public function resetForm()
    {
        $this->tutorId = null;
        $this->name = '';
        $this->birth_date = '';
        $this->cpf = '';
        $this->email = '';
        $this->phone = '';
        $this->address = '';
        $this->number = '';
        $this->neighborhood = '';
        $this->complement = '';
        $this->zipcode = '';
        $this->state_id = '';
        $this->city_id = '';
        $this->whatsapp_opt_in = '';
        $this->notify_email = true;
        $this->notify_sms = false;
        $this->portal_notify_marketing = false;
        $this->cities = [];
        $this->resetValidation();
    }

    public function updatedStateId($value)
    {
        $this->city_id = '';
        $this->cities = [];
        if ($value) {
            $this->loadCities();
        }
    }

    public function updatedZipcode($value)
    {
        $cep = preg_replace('/\D/', '', $value ?? '');
        if (strlen($cep) !== 8) {
            return;
        }

        $result = app(CepService::class)->lookup($cep);
        if (!$result) {
            return;
        }

        $this->address = $result->street;
        $this->neighborhood = $result->neighborhood;

        $state = State::where('uf', $result->state)->first();
        if ($state) {
            $this->state_id = (string) $state->id;
            $this->loadCities();

            $city = City::where('state_id', $state->id)
                ->where('name', $result->city)
                ->first();
            if ($city) {
                $this->city_id = (string) $city->id;
            }
        }
    }

    protected function loadCities()
    {
        if ($this->state_id) {
            $this->cities = City::where('state_id', $this->state_id)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->toArray();
        }
    }

    public function save()
    {
        $this->state_id = $this->state_id ?: null;
        $this->city_id = $this->city_id ?: null;
        $cleanCpf = preg_replace('/[^0-9]/', '', (string) ($this->cpf ?? ''));
        $this->cpf = $cleanCpf !== '' ? $cleanCpf : null;
        $cleanEmail = trim((string) ($this->email ?? ''));
        $this->email = $cleanEmail !== '' ? $cleanEmail : null;

        $id = $this->tutorId;

        $rules = $this->rules;
        if ($id) {
            $rules['cpf'] = 'nullable|cpf|unique:tutors,cpf,' . $id;
            $rules['email'] = 'nullable|email|unique:tutors,email,' . $id;
        }

        $this->validate($rules);

        foreach (['address', 'number', 'neighborhood', 'complement', 'zipcode'] as $f) {
            $this->$f = $this->$f ?: null;
        }

        $data = [
            'name' => $this->name,
            'birth_date' => $this->birth_date ?: null,
            'cpf' => $this->cpf,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'number' => $this->number,
            'neighborhood' => $this->neighborhood,
            'complement' => $this->complement,
            'zipcode' => $this->zipcode,
            'state_id' => $this->state_id,
            'city_id' => $this->city_id,
            'notify_sms' => (bool) $this->notify_sms,
            'notify_whatsapp' => $this->whatsapp_opt_in === '1',
            'notify_email' => (bool) $this->notify_email,
            'portal_notify_marketing' => (bool) $this->portal_notify_marketing,
        ];

        if ($this->whatsapp_opt_in === '1') {
            $data['whatsapp_opt_in'] = true;
            $data['whatsapp_opt_in_at'] = now();
            $data['whatsapp_opt_out_at'] = null;
            $data['whatsapp_opt_in_source'] = 'tutor_form';
        } elseif ($this->whatsapp_opt_in === '0') {
            $data['whatsapp_opt_in'] = false;
            $data['whatsapp_opt_out_at'] = now();
            $data['whatsapp_opt_in_source'] = 'tutor_form_optout';
        } else {
            $data['whatsapp_opt_in'] = null;
        }

        try {
            if ($id) {
                $tutor = Tutor::findOrFail($id);
                $oldWhatsapp = $tutor->whatsapp_opt_in;
                $oldMarketing = (bool) $tutor->portal_notify_marketing;
                $tutor->update($data);

                if ($oldWhatsapp !== $tutor->whatsapp_opt_in && method_exists($tutor, 'recordConsent')) {
                    $tutor->recordConsent('whatsapp_notifications', $tutor->whatsapp_opt_in === true, 'tutor_form');
                }
                if ($oldMarketing !== (bool) $tutor->portal_notify_marketing && method_exists($tutor, 'recordConsent')) {
                    $tutor->recordConsent('commercial_marketing', (bool) $tutor->portal_notify_marketing, 'tutor_form');
                }
            } else {
                $tutor = Tutor::create($data);
                if ($tutor->whatsapp_opt_in !== null && method_exists($tutor, 'recordConsent')) {
                    $tutor->recordConsent('whatsapp_notifications', $tutor->whatsapp_opt_in === true, 'tutor_form');
                }
            }
        } catch (\Exception $e) {
            session()->flash('error', 'Erro ao salvar tutor: ' . $e->getMessage());
            return;
        }

        $this->dispatch('tutor-saved');
        $this->dispatch('close-modal');
    }

    public function render()
    {
        return view('livewire.tutor-form');
    }
}
