<?php

declare(strict_types=1);

namespace App\Form;

use App\Security\PasswordPolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Новый пароль: используется при сбросе пароля и (с require_current_password) в профиле.
 *
 * @extends AbstractType<mixed>
 */
final class ChangePasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['require_current_password']) {
            $builder->add('currentPassword', PasswordType::class, [
                'label' => 'Текущий пароль',
                'mapped' => false,
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new NotBlank(message: 'Введите текущий пароль.'),
                    new UserPassword(message: 'Неверный текущий пароль.'),
                ],
            ]);
        }

        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'mapped' => false,
            'invalid_message' => 'Пароли не совпадают.',
            'first_options' => [
                'label' => 'Новый пароль',
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => PasswordPolicy::constraints(),
            ],
            'second_options' => [
                'label' => 'Повторите новый пароль',
                'attr' => ['autocomplete' => 'new-password'],
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'require_current_password' => false,
        ]);
        $resolver->setAllowedTypes('require_current_password', 'bool');
    }
}
