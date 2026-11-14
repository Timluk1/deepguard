<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\Ecosystem;
use App\Validator\ValidLockfile;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Форма создания проекта. Не привязана к сущности: данные (массив) передаются в ProjectService::create().
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Название проекта',
                'attr' => ['maxlength' => 120, 'placeholder' => 'Например, my-shop-backend'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Укажите название проекта.'),
                    new Assert\Length(max: 120, maxMessage: 'Название не должно быть длиннее {{ limit }} символов.'),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('ecosystem', EnumType::class, [
                'label' => 'Экосистема',
                'class' => Ecosystem::class,
                'choice_label' => static fn (Ecosystem $ecosystem): string => $ecosystem->label(),
                'constraints' => [
                    new Assert\NotNull(message: 'Выберите экосистему.'),
                ],
            ])
            ->add('lockfile', FileType::class, [
                'label' => 'Lock-файл',
                'mapped' => false,
                'help' => 'composer.lock или package-lock.json, до 5 МБ',
                'attr' => ['accept' => '.lock,.json,application/json'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Загрузите lock-файл.'),
                    new ValidLockfile(),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
