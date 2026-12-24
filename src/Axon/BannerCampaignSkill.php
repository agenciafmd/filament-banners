<?php

declare(strict_types=1);

namespace Agenciafmd\Banners\Axon;

use Agenciafmd\Axon\Skills\AxonSkill;

/**
 * A criação de um banner com a arte gerada pelo chat.
 */
final class BannerCampaignSkill extends AxonSkill
{
    public function name(): string
    {
        return 'campanha-com-banner';
    }

    public function title(): string
    {
        return 'Campanha com banner';
    }

    public function whenToUse(): string
    {
        return 'Quando o usuário quiser criar um banner novo com a arte gerada pelo chat, ou montar a peça de uma campanha para o site. Não use se o usuário já anexou as imagens prontas.';
    }

    public function tools(): array
    {
        return ['generate_image', 'banners_list', 'banners_create'];
    }

    public function instructions(): string
    {
        return <<<'TXT'
            Objetivo: criar um banner desativado, com a arte do desktop e a do celular, para o usuário revisar no painel.

            1. Reúna o que faltar em uma única pergunta: o objetivo da campanha, o link de destino, as datas de início e fim (opcionais) e o estilo da imagem. Não pergunte o que o usuário já disse.
            2. Procure com banners_list um banner com o mesmo nome. Se existir, avise e pergunte se deve seguir.
            3. Avise que serão geradas duas imagens, que cada uma tem custo e que cada uma pede confirmação.
            4. Gere a imagem do desktop com aspect_ratio 16:9 e aguarde a confirmação.
            5. Depois de confirmada, gere a do celular com aspect_ratio 9:16, descrevendo a mesma cena, as mesmas cores e o mesmo estilo.
            6. Com os dois file ids, chame banners_create: a 16:9 em desktop e em notebook, e a 9:16 em mobile. Envie is_active como false.
            7. Diga que o banner está desativado e que o usuário deve conferir os cortes antes de ativar.

            Regras:
            - Na descrição da imagem, peça "sem texto e sem logotipos" e um espaço livre para o título.
            - Não gere pessoas reais, marcas de terceiros nem personagens conhecidos.
            - Gere uma imagem por vez. Se o usuário não gostar, pergunte o que mudar antes de gerar outra.
            - Use só os file ids devolvidos pelas tools. Nunca invente um.
            TXT;
    }
}
