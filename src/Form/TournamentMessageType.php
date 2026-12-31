<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Email from an organizer to the players of their tournament (plain text only).
 *
 * @extends AbstractType<array{subject: string, body: string, replyToSender: bool}>
 */
final class TournamentMessageType extends AbstractType
{
    public const SUBJECT_MAX_LENGTH = 150;
    public const BODY_MAX_LENGTH = 5000;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', TextType::class, [
                'label' => 'tournament.messages.subject_label',
                'attr' => ['maxlength' => self::SUBJECT_MAX_LENGTH],
                'constraints' => [
                    new Assert\NotBlank(message: 'tournament.messages.subject_required'),
                    new Assert\Length(max: self::SUBJECT_MAX_LENGTH, maxMessage: 'tournament.messages.too_long'),
                ],
            ])
            ->add('body', TextareaType::class, [
                'label' => 'tournament.messages.body_label',
                'attr' => ['rows' => 10, 'maxlength' => self::BODY_MAX_LENGTH],
                'constraints' => [
                    new Assert\NotBlank(message: 'tournament.messages.body_required'),
                    new Assert\Length(max: self::BODY_MAX_LENGTH, maxMessage: 'tournament.messages.too_long'),
                ],
            ])
            ->add('replyToSender', CheckboxType::class, [
                'label' => 'tournament.messages.reply_to_label',
                'required' => false,
            ]);
    }
}
