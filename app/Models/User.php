<?php

namespace App\Models;

use App\Notifications\TeamMemberInvite;
use App\Notifications\VerifyEmailWithCode;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'verification_code', 'invite_token_hash'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'verification_code_expires_at' => 'datetime',
            'invite_token_expires_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged('password')) {
                MobileAccessToken::query()->where('user_id', $user->id)->delete();
            }
        });
    }

    /**
     * True solo per il superutente fisso ("root"): bypassa ogni controllo
     * di permesso (vedi Gate::before in AppServiceProvider::boot()). Non va
     * mai confuso con le "azioni" (i ruoli spatie/laravel-permission
     * assegnabili da Gestione utenti) - quello è un sistema completamente
     * separato per tutti gli utenti non-root.
     */
    public function isRoot(): bool
    {
        return $this->role === 'root';
    }

    /**
     * Sovrascrive l'invio di verifica email di default di Laravel (un link
     * "clicca qui"): generiamo invece un codice a 6 cifre, lo salviamo con
     * una scadenza di 15 minuti, e lo inviamo via email da inserire a mano
     * nella pagina di conferma.
     */
    public function sendEmailVerificationNotification(): void
    {
        $code = (string) random_int(100000, 999999);

        $this->forceFill([
            'verification_code' => $code,
            'verification_code_expires_at' => now()->addMinutes(15),
        ])->save();

        $this->notify(new VerifyEmailWithCode($code));
    }

    /**
     * Genera e invia un nuovo link di invito ("Aggiungi persona al team",
     * vedi Admin\UsersController::store()/resendInvite()): come per i
     * token macchina dell'agente, nel DB finisce solo l'hash - il link
     * (quindi il token in chiaro) esiste solo nell'email inviata, mai
     * salvato altrove. Valido 7 giorni; rigenerarlo invalida sempre quello
     * precedente (un solo invito attivo per persona alla volta).
     */
    public function issueInviteToken(): string
    {
        $plainTextToken = Str::random(64);

        $this->forceFill([
            'invite_token_hash' => hash('sha256', $plainTextToken),
            'invite_token_expires_at' => now()->addDays(7),
        ])->save();

        $this->notify(new TeamMemberInvite($plainTextToken));

        return $plainTextToken;
    }

    /**
     * True se questo token (in chiaro, dal link cliccato) corrisponde
     * all'invito attivo e non è scaduto.
     */
    public function inviteTokenIsValid(string $plainTextToken): bool
    {
        if (blank($this->invite_token_hash) || $this->invite_token_expires_at?->isPast()) {
            return false;
        }

        return hash_equals($this->invite_token_hash, hash('sha256', $plainTextToken));
    }

    /**
     * Consuma l'invito: imposta la password scelta, conferma l'email (chi
     * ha cliccato il link ricevuto per email l'ha per forza controllata) e
     * invalida il token, così il link non è più riutilizzabile.
     */
    public function completeInvite(string $password): void
    {
        $this->forceFill([
            'password' => Hash::make($password),
            'email_verified_at' => $this->email_verified_at ?? now(),
            'invite_token_hash' => null,
            'invite_token_expires_at' => null,
        ])->save();
    }

    /**
     * In attesa che la persona invitata imposti la propria password -
     * mostrato in "Gestione utenti" per distinguerla da un account già
     * attivo, con l'opzione di rimandare l'invito se il link è scaduto.
     */
    public function hasPendingInvite(): bool
    {
        return filled($this->invite_token_hash);
    }

    /**
     * Rango più alto tra le azioni assegnate a questo utente (vedi
     * Role::position, sezione 11 della guida: gerarchia in stile Discord -
     * le azioni si riordinano dalla pagina "Azioni e permessi", non nel
     * codice). Root è sempre in cima, sopra qualunque azione (PHP_INT_MAX,
     * mai superabile riordinando le azioni). Un utente senza azioni non ha
     * alcun rango (null): non vede nessuno "sotto" di sé.
     */
    public function highestRolePosition(): ?int
    {
        if ($this->isRoot()) {
            return PHP_INT_MAX;
        }

        return $this->roles->max('position');
    }
}
