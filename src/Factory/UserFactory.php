<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Le mot de passe en clair (`plainPassword`) est haché par le hasher Symfony ; le hash est mémorisé
 * par mot de passe pour ne pas recalculer un bcrypt/argon à chaque client aléatoire.
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    /** @var array<string, string> */
    private static array $hashes = [];

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'roles' => [],
            'plainPassword' => 'motdepasse',
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $a): User {
            $user = (new User())
                ->setEmail($a['email'])
                ->setRoles($a['roles']);
            $clair = $a['plainPassword'];
            self::$hashes[$clair] ??= $this->passwordHasher->hashPassword($user, $clair);

            return $user->setPassword(self::$hashes[$clair]);
        });
    }
}
