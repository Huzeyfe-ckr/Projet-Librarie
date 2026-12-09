<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Petit mot facultatif envoyé avec une demande d'échange (premier message de la conversation).
 */
class ExchangeRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('message', TextareaType::class, [
            'required' => false,
            'attr' => [
                'rows' => 3,
                'maxlength' => 2000,
                'placeholder' => 'Bonjour, est-il toujours disponible ? (facultatif)',
            ],
            'constraints' => [
                new Length(max: 2000, maxMessage: 'Ton message est trop long (2000 caractères maximum).'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Session expirée, réessaie.',
        ]);
    }
}
