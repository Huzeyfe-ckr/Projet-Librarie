<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Avis ou question sous une annonce. Le texte est nettoyé des espaces autour (option trim du champ).
 */
class CommentType extends AbstractType
{
    public const LENGTH_MESSAGE = 'Ton avis doit faire entre 3 et 1000 caractères.';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('content', TextareaType::class, [
            'label' => 'Ta question ou ton avis',
            'attr' => [
                'rows' => 3,
                'minlength' => 3,
                'maxlength' => 1000,
                'placeholder' => 'Par exemple : la couverture est-elle abîmée ?',
            ],
            'constraints' => [
                new NotBlank(message: self::LENGTH_MESSAGE),
                new Length(min: 3, max: 1000, minMessage: self::LENGTH_MESSAGE, maxMessage: self::LENGTH_MESSAGE),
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
