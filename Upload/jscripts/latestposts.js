/**
 * Latest Posts sidebar for MyBB 1.8: tabs and preview cards
 */
(function()
{
	var sidebar = document.querySelector('.latestposts_sidebar');
	if(!sidebar || !document.documentElement.closest)
	{
		return;
	}

	function each(selector, callback, parent)
	{
		Array.prototype.forEach.call((parent || sidebar).querySelectorAll(selector), callback);
	}

	/* Tabs */

	sidebar.classList.add('latestposts_js');

	each('.latestposts_tabs a', function(tab)
	{
		tab.addEventListener('click', function(event)
		{
			event.preventDefault();
			close();
			each('.latestposts_tabs a', function(other)
			{
				other.setAttribute('aria-selected', other === tab ? 'true' : 'false');
			});
			each('.latestposts_row', function(row)
			{
				row.hidden = row.getAttribute('data-tab') !== tab.getAttribute('data-tab');
			});
		});
	});

	/* Preview cards */

	var card = document.createElement('div');
	card.className = 'popup_menu latestposts_float';
	var current = null, wanted = null, opening, closing, resting = null, path = [], sending = false;

	function open(cell)
	{
		clearTimeout(closing);
		clearTimeout(opening);
		if(current === cell)
		{
			return;
		}
		if(current)
		{
			current.classList.remove('latestposts_active');
		}
		current = cell;
		cell.classList.add('latestposts_active');

		card.innerHTML = cell.querySelector('.latestposts_card').innerHTML;
		card.style.top = (cell.getBoundingClientRect().top - sidebar.getBoundingClientRect().top - 4) + 'px';
		card.classList.add('latestposts_open');
	}

	function close()
	{
		clearTimeout(opening);
		clearTimeout(closing);
		wanted = null;
		if(current)
		{
			current.classList.remove('latestposts_active');
			current = null;
		}
		card.classList.remove('latestposts_open');
	}

	function closeSoon()
	{
		clearTimeout(closing);
		closing = setTimeout(close, 260);
	}

	// The safe triangle: rows that the pointer crosses on its way to the card do
	// not replace it. The triangle runs from where the pointer was to the near
	// edge of the card.
	function side(p, a, b)
	{
		return (p.x - b.x) * (a.y - b.y) - (a.x - b.x) * (p.y - b.y);
	}

	function headingForCard()
	{
		var now = path[path.length - 1], from = path[0];
		if(!now || !current || (resting && resting.x === now.x && resting.y === now.y))
		{
			return false;
		}
		var box = card.getBoundingClientRect();
		var x = box.left > from.x ? box.left : box.right;
		var top = {x: x, y: box.top - 12}, bottom = {x: x, y: box.bottom + 12};
		var a = side(now, from, top), b = side(now, top, bottom), c = side(now, bottom, from);

		return Math.abs(now.x - x) < Math.abs(from.x - x) && !((a < 0 || b < 0 || c < 0) && (a > 0 || b > 0 || c > 0));
	}

	function consider(cell)
	{
		clearTimeout(opening);
		wanted = cell;
		if(headingForCard())
		{
			resting = path[path.length - 1];
			opening = setTimeout(function()
			{
				if(wanted)
				{
					consider(wanted);
				}
			}, 220);
		}
		else if(current)
		{
			open(cell);
		}
		else
		{
			opening = setTimeout(function()
			{
				open(cell);
			}, 120);
		}
	}

	function markRead(button)
	{
		var tid = current.getAttribute('data-tid'), request = new XMLHttpRequest();
		sending = true;
		request.open('POST', 'misc.php');
		request.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
		request.onload = function()
		{
			var answer = {};
			try
			{
				answer = JSON.parse(request.responseText);
			}
			catch(e) {}

			sending = false;
			if(!answer.success)
			{
				return;
			}
			each('.latestposts_post[data-tid="' + tid + '"]', function(cell)
			{
				cell.classList.remove('latestposts_unread');
				cell.classList.add('latestposts_read');
				each('.latestposts_dot, .latestposts_markread', function(element)
				{
					element.parentNode.removeChild(element);
				}, cell);
			});
			if(button.parentNode)
			{
				button.parentNode.removeChild(button);
			}
			each('.latestposts_new', function(row)
			{
				row.querySelector('a').innerHTML = answer.newposts;
				row.hidden = !answer.newposts;
			});
		};
		request.onerror = function()
		{
			sending = false;
		};
		request.send('action=latestposts_markread&tid=' + tid + '&my_post_key=' + encodeURIComponent(window.my_post_key));
	}

	// Without a mouse there is nothing to hover with: a tap opens the thread
	if(!sidebar.querySelector('.latestposts_card') || (window.matchMedia && !window.matchMedia('(hover: hover)').matches))
	{
		return;
	}
	sidebar.appendChild(card);

	document.addEventListener('mousemove', function(event)
	{
		path.push({x: event.clientX, y: event.clientY});
		if(path.length > 4)
		{
			path.shift();
		}
	});

	each('.latestposts_post', function(cell)
	{
		cell.addEventListener('mouseenter', function()
		{
			clearTimeout(closing);
			consider(cell);
		});
		cell.addEventListener('mouseleave', function()
		{
			wanted = null;
			clearTimeout(opening);
			closeSoon();
		});
		// For the keyboard. A click focuses too, but leaves for the thread anyway
		cell.querySelector('.latestposts_subject').addEventListener('focus', function()
		{
			open(cell);
		});
	});

	card.addEventListener('mouseenter', function()
	{
		wanted = null;
		clearTimeout(closing);
		clearTimeout(opening);
	});
	card.addEventListener('mouseleave', closeSoon);
	card.addEventListener('click', function(event)
	{
		var button = event.target.closest('.latestposts_markread');
		if(button)
		{
			event.preventDefault();
			if(current && !sending)
			{
				markRead(button);
			}
		}
	});

	sidebar.addEventListener('focusout', function(event)
	{
		if(event.relatedTarget && !sidebar.contains(event.relatedTarget))
		{
			close();
		}
	});
	document.addEventListener('keydown', function(event)
	{
		if(event.key === 'Escape')
		{
			close();
		}
	});
})();
