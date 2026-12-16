<?php

namespace App\Support;

/**
 * Where the trail comes from: a first list of aptitudes for the teacher to adapt and the sources read for the project.
 *
 * The texts are our own wording of what each source says. Citing an institution does not mean that it approved ZeraFase.
 */
final class AptitudeCatalog
{
    /**
     * Themes from the "marcas formativas", rewritten as something a teacher can see happening in class.
     *
     * @var list<array{name: string, description: string}>
     */
    public const STARTER = [
        ['name' => 'Domínio da matéria', 'description' => 'Usa os conceitos e as técnicas da aula para resolver uma situação prática.'],
        ['name' => 'Visão crítica', 'description' => 'Compara caminhos, relaciona causas e consequências e justifica o que decidiu.'],
        ['name' => 'Criatividade e iniciativa', 'description' => 'Propõe soluções próprias e adapta o plano quando algo muda.'],
        ['name' => 'Colaboração e comunicação', 'description' => 'Trabalha com o grupo e explica as ideias de um jeito que os outros entendem.'],
        ['name' => 'Autonomia digital', 'description' => 'Escolhe a ferramenta certa, confere as informações e cuida da segurança na internet.'],
        ['name' => 'Atitude sustentável', 'description' => 'Age com respeito e usa bem o tempo, os materiais e a energia.'],
    ];

    /**
     * @var list<array{citation: string, url: string, use: string}>
     */
    public const REFERENCES = [
        [
            'citation' => 'BRASIL. Lei nº 9.394, de 20 de dezembro de 1996 (LDB), art. 24, inciso V.',
            'url' => 'https://www.planalto.gov.br/ccivil_03/leis/l9394.htm',
            'use' => 'Avaliar o período inteiro e dar mais peso ao caminho do que a uma prova final. O artigo trata da educação básica; aqui ele serve de princípio.',
        ],
        [
            'citation' => 'SENAC. Departamento Nacional. Avaliação da aprendizagem. 2. ed. Rio de Janeiro, 2022. (Documentos Técnicos do Modelo Pedagógico Senac, 5).',
            'url' => 'https://espacodocente.senac.br/wp-content/uploads/2024/04/DocTec5_AvaliacaoApren_2022.pdf',
            'use' => 'Observar no começo, durante e no fim. Escrever cada aptidão como uma ação em uma situação. Mostrar ao aluno tudo o que foi registrado e guardar a confirmação de que ele leu.',
        ],
        [
            'citation' => 'SENAC. Departamento Nacional. Marcas formativas. Rio de Janeiro, 2024. (Documentos Técnicos do Modelo Pedagógico Senac, 10).',
            'url' => 'https://espacodocente.senac.br/wp-content/uploads/2024/04/DocTec10_MarcasFormativas_2024_v6.pdf',
            'use' => 'Os temas da lista inicial de aptidões, escritos com as nossas palavras.',
        ],
        [
            'citation' => 'BROOKHART, S. M. Appropriate criteria: key to effective rubrics. Frontiers in Education, v. 3, 2018.',
            'url' => 'https://doi.org/10.3389/feduc.2018.00022',
            'use' => 'Quatro níveis, descritos pelo que se vê no trabalho do aluno, sem elogio nem nota.',
        ],
        [
            'citation' => 'HATTIE, J. et al. Feedback that leads to improvement in student essays: testing the hypothesis that "where to next" feedback is most powerful. Frontiers in Education, v. 6, 2021.',
            'url' => 'https://doi.org/10.3389/feduc.2021.645758',
            'use' => 'O campo Próximo passo. No estudo, com 3.204 estudantes, dizer para onde ir depois foi o que mais melhorou os textos.',
        ],
        [
            'citation' => 'LAW, C.-Y. et al. An empirical study of user perceived usefulness and preference of open learner model visualisations. IEEE VL/HCC, 2016.',
            'url' => 'https://nzjohng.github.io/publications/papers/vlhcc2016_2.pdf',
            'use' => 'As barras como leitura principal e o mapa como visão geral. Na pesquisa, com 64 pessoas de uma universidade, as barras foram a forma mais útil e o gráfico de teia ficou em sétimo entre onze.',
        ],
    ];
}
