<?php

namespace App\Http\Controllers;

class HomeController extends Controller
{
    public function index()
    {
        // Get the current hour (24-hour format)
        $currentHour = date('H');

        // Determine the greeting based on the hour
        if ($currentHour >= 5 && $currentHour < 12) {
            $greeting = 'Good Morning';
        } elseif ($currentHour >= 12 && $currentHour < 18) {
            $greeting = 'Good Afternoon';
        } else {
            $greeting = 'Good Evening';
        }



//        $result = OpenAI::chat()->create([
//            'model' => 'gpt-3.5-turbo',
//            'messages' => [
//                ['role' => 'user', 'content' => $greeting],
//            ],
//        ]);
//        // Get the generated text
//        $greeting = $result->choices[0]->message->content;

        return view('home', ['greeting' => $greeting]);

    }
}
