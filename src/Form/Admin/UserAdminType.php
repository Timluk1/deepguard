<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<User>
 */
final class UserAdminType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('roles', ChoiceType::class, [
                'label' => 'Роли',
                'choices' => [
                    'Пользователь (ROLE_USER)' => 'ROLE_USER',
                    'Администратор (ROLE_ADMIN)' => 'ROLE_ADMIN',
                ],
                'multiple' => true,
                'expanded' => true,
            ])
            ->add('isVerified', CheckboxType::class, [
                'label' => 'Email подтверждён',
                'required' => false,
                'getter' => static fn (User $user, FormInterface $form): bool => $user->isVerified(),
                'setter' => static function (User $user, bool $value, FormInterface $form): void {
                    $user->setIsVerified($value);
                },
            ])
            ->add('isBlocked', CheckboxType::class, [
                'label' => 'Заблокирован',
                'required' => false,
                'getter' => static fn (User $user, FormInterface $form): bool => $user->isBlocked(),
                'setter' => static function (User $user, bool $value, FormInterface $form): void {
                    $user->setIsBlocked($value);
                },
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
